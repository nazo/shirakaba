<?php

declare(strict_types=1);

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;

require 'vendor/autoload.php';

function gitOutput(string ...$args): string
{
    $process = proc_open(['git', ...$args], [1 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start Git.');
    }
    $result = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($process) !== 0 || $result === false) {
        throw new RuntimeException('Cannot read comparison history. Fetch both commits.');
    }
    return $result;
}

// Parse tracked files without executing either revision of the application.
function conditions(string $commit, string $prefix): array
{
    $parser = new ParserFactory()->createForNewestSupportedVersion();
    $finder = new NodeFinder();
    $printer = new Standard();
    $result = ['checks' => [], 'routes' => [], 'config' => []];
    $files = explode("\0", gitOutput('ls-tree', '-rz', '--name-only', $commit, '--', $prefix ?: '.'));
    foreach ($files as $file) {
        $path = substr($file, strlen($prefix));
        $php = preg_match('~^(src|tests)/.*\.php$~', $path);
        if (
            !$php
            && !in_array(
                $path,
                [
                    'composer.json',
                    'phpstan.neon',
                    'phpstan.neon.dist',
                    'phpunit.xml',
                    'phpunit.xml.dist',
                    'openapi.json',
                    'bin/app',
                    'tools/compare.php',
                    '.github/workflows/verify.yml',
                ],
                true,
            )
        ) {
            continue;
        }
        $source = gitOutput('show', "$commit:$file");
        if (!$php) {
            $result['config'][$path] = $source;
            if ($path === 'openapi.json') {
                $spec = json_decode($source, true, flags: JSON_THROW_ON_ERROR);
                foreach ($spec['paths'] as $route => $operations) {
                    foreach ($operations as $method => $operation) {
                        if (is_array($operation) && isset($operation['x-shirakaba-access'])) {
                            $result['routes'][strtoupper($method) . ' ' . $route] = [$operation['x-shirakaba-access'], $operation['security'] ?? null];
                        }
                    }
                }
            }
            continue;
        }
        $nodes = $parser->parse($source) ?? [];
        $test = str_starts_with($path, 'tests/');
        $record = static function (string $key, Node $node) use (&$result, $path): void {
            $result['checks'][$key][] = $path . ':' . $node->getStartLine();
        };
        if ($test) {
            foreach ($finder->findInstanceOf($nodes, Node\Stmt\ClassMethod::class) as $method) {
                $name = $method->name->toString();
                $attributes = $finder->findInstanceOf($method->attrGroups, Node\Attribute::class);
                if (str_starts_with($name, 'test') || array_any($attributes, static fn ($a) => $a->name->getLast() === 'Test')) {
                    $record("test $path::$name", $method);
                }
                foreach ($finder->findInstanceOf($method->stmts ?? [], Node\Expr\CallLike::class) as $call) {
                    if (($call->name ?? null) instanceof Node\Identifier && preg_match('/^(assert|expect|fail)/', $call->name->name)) {
                        $record("assertion $path::$name " . $call->name->name, $call);
                        $result['assertions'][$path][$name][] = $printer->prettyPrintExpr($call);
                    }
                }
            }
        }
        foreach ($finder->findInstanceOf($nodes, Node\Attribute::class) as $attribute) {
            if (in_array($attribute->name->getLast(), ['RequiredScope', 'Authenticated', 'Authorize'], true)) {
                $record('access attribute ' . $printer->prettyPrint([$attribute]), $attribute);
            }
        }
        foreach ($finder->findInstanceOf($nodes, Node\Expr\CallLike::class) as $call) {
            $name = $call->name ?? null;
            if (!$name instanceof Node\Identifier || $call->isFirstClassCallable()) {
                continue;
            }
            if (in_array($name->name, ['middleware', 'scoped', 'requireProject'], true)) {
                foreach ($call->getArgs() as $argument) {
                    $record($name->name . '(' . $printer->prettyPrintExpr($argument->value) . ')', $argument);
                }
            }
            if (in_array($name->name, ['withoutScope', 'markTestSkipped', 'markTestIncomplete'], true)) {
                $result['bypasses'][$name->name][] = $path . ':' . $call->getStartLine();
            }
        }
        foreach ($finder->findInstanceOf($nodes, Node\Scalar\String_::class) as $literal) {
            if (preg_match('/\bWHERE\b(.*)/is', $literal->value, $match)) {
                preg_match_all('/\b(?:[a-z]+\.)?(?:organisation|tenant_id|organisation_id|o\.id)\s*=\s*\?/i', $match[1], $filters);
                foreach ($filters[0] as $filter) {
                    $record('tenant predicate ' . strtolower(preg_replace('/\s+/', '', $filter)), $literal);
                }
            }
        }
    }
    return $result;
}

function report(string $level, string $message): void
{
    echo "::{$level}::", strtr($message, ['%' => '%25', "\n" => '%0A', "\r" => '%0D']), PHP_EOL;
}

function compare(array $base, array $head): int
{
    $errors = [];
    foreach ($base['config'] as $path => $old) {
        $new = $head['config'][$path] ?? null;
        if ($new === null) {
            $errors[] = "Removed $path";
        } elseif ($old !== $new) {
            report('warning', "Review changes to $path");
            if (str_starts_with($path, 'phpunit.')) {
                $previous = new DOMDocument();
                $current = new DOMDocument();
                if (!$previous->loadXML($old, LIBXML_NONET) || !$current->loadXML($new, LIBXML_NONET)) {
                    throw new RuntimeException("Invalid $path");
                }
                foreach ($previous->documentElement->attributes as $attribute) {
                    if (
                        str_starts_with($attribute->name, 'failOn')
                        && in_array($attribute->value, ['true', '1'], true)
                        && !in_array($current->documentElement->getAttribute($attribute->name), ['true', '1'], true)
                    ) {
                        $errors[] = "$path disabled " . $attribute->name;
                    }
                }
            }
            if (str_starts_with($path, 'phpstan.')) {
                $level = static fn ($text) => preg_match('/^\s*level:\s*(max|\d+)\b/m', $text, $m) ? $m[1] : null;
                $from = $level($old);
                $to = $level($new);
                if ($from !== null && ($to === null || $to !== 'max' && ($from === 'max' || (int) $to < (int) $from))) {
                    $errors[] = "$path level reduced from $from to " . ($to ?? 'unspecified');
                }
            }
        }
    }
    foreach ($head['config'] as $path => $_) {
        if (!isset($base['config'][$path])) {
            report('warning', "Review added $path");
        }
    }
    foreach ($base['routes'] as $route => [$access, $security]) {
        [$next, $requirements] = $head['routes'][$route] ?? [null, null];
        if ($next === null) {
            report('warning', "Removed or undocumented operation $route");
        } elseif ($next !== $access || $security !== $requirements) {
            if (array_diff(explode('+', $access), explode('+', $next), ['public']) !== []) {
                $errors[] = "$route access changed from $access to $next";
            } else {
                report('warning', "Review $route security requirements");
            }
        }
    }
    foreach ($base['checks'] as $key => $locations) {
        $lost = count($locations) - count($head['checks'][$key] ?? []);
        if ($lost > 0) {
            $errors[] = "Removed $lost occurrence(s) of $key (base: " . implode(', ', $locations) . ')';
        }
    }
    foreach ($head['bypasses'] ?? [] as $name => $locations) {
        if (count($locations) > count($base['bypasses'][$name] ?? [])) {
            $errors[] = "Added $name at " . implode(', ', $locations);
        }
    }
    foreach ($base['assertions'] ?? [] as $path => $methods) {
        foreach ($methods as $name => $calls) {
            if (array_diff($calls, $head['assertions'][$path][$name] ?? [])) {
                report('warning', "Review changed assertions in $path::$name");
            }
        }
    }
    foreach ($errors as $error) {
        report('error', $error);
    }
    return $errors === [] ? 0 : 1;
}

$prefix = isset($argv[3]) ? rtrim($argv[3], '/') . '/' : '';
$revisions = [];
foreach ([$argv[1] ?? '', $argv[2] ?? 'HEAD'] as $ref) {
    $revisions[] = trim(gitOutput('rev-parse', '--verify', '--end-of-options', $ref . '^{commit}'));
}
[$base, $head] = $revisions;
echo "Comparing $base with $head", PHP_EOL;
exit(compare(conditions($base, $prefix), conditions($head, $prefix)));
