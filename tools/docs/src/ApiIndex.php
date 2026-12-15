<?php

declare(strict_types=1);

namespace Shirakaba\Tools\Docs;

/**
 * Builds packages/docs/api.md: every public class, interface, enum and trait of every
 * package with the first sentence of its documentation and its path once installed
 *. Classes marked @internal or in an Internal namespace are left out.
 */
final readonly class ApiIndex
{
    /** @return array<string, array{kind:string,summary:string,path:string,signatures:list<string>}> */
    public static function catalogue(string $packages): array
    {
        $container = new \PHPStan\DependencyInjection\ContainerFactory(dirname($packages))->create(
            sys_get_temp_dir() . '/shirakaba-api-' . substr(hash('sha256', $packages), 0, 12),
            [],
            [$packages],
        );
        $reflection = $container->getByType(\PHPStan\Reflection\ReflectionProvider::class);
        $verbosity = \PHPStan\Type\VerbosityLevel::typeOnly();
        $types = [];
        $directories = glob($packages . '/*', GLOB_ONLYDIR);
        foreach ($directories === false ? [] : $directories as $directory) {
            foreach (self::types($directory . '/src', basename($directory)) as [$name, $kind, $summary, $path]) {
                $class = $reflection->getClass($name);
                $signatures = [];
                foreach ($class->getNativeReflection()->getMethods() as $method) {
                    if (
                        !$method->isPublic()
                        || $method->getDeclaringClass()->getName() !== $name
                        || str_contains((string) $method->getDocComment(), '@internal')
                    ) {
                        continue;
                    }
                    $member = $class->getNativeMethod($method->getName());
                    foreach ($member->getVariants() as $variant) {
                        $parameters = [];
                        foreach ($variant->getParameters() as $parameter) {
                            $default = $parameter->getDefaultValue();
                            $parameters[] =
                                $parameter->getType()->describe($verbosity)
                                . ' '
                                . ($parameter->passedByReference()->yes() ? '&' : '')
                                . ($parameter->isVariadic() ? '...' : '')
                                . '$'
                                . $parameter->getName()
                                . ($default === null ? '' : ' = ' . $default->describe(\PHPStan\Type\VerbosityLevel::value()));
                        }
                        $signatures[] =
                            ($method->isStatic() ? 'static ' : '')
                            . $method->getName()
                            . '('
                            . implode(', ', $parameters)
                            . ')'
                            . ($method->getName() === '__construct' ? '' : ': ' . $variant->getReturnType()->describe($verbosity));
                    }
                }
                $types[$name] = compact('kind', 'summary', 'path', 'signatures');
            }
        }

        return $types;
    }

    /** @param array<string, array{kind:string,summary:string,path:string,signatures:list<string>}> $types */
    public static function markdown(array $types): string
    {
        $lines = ['# API index', '', 'Generated from this release with PHPStan reflection. Paths are relative to `vendor/shirakaba/`.'];
        $previous = '';
        foreach ($types as $name => $type) {
            $package = explode('/', $type['path'])[0];
            if ($package !== $previous) {
                $lines[] = "\n## shirakaba/" . $package;
                $previous = $package;
            }
            $lines[] = "\n### `" . $name . "`\n";
            $lines[] = rtrim($type['kind'] . ' · `' . $type['path'] . '` ' . $type['summary']);
            if ($type['signatures'] !== []) {
                $lines[] = "\n```text\n" . implode("\n", $type['signatures']) . "\n```";
            }
        }

        return implode("\n", $lines) . "\n";
    }

    public static function generate(string $packages): string
    {
        return self::markdown(self::catalogue($packages));
    }

    /**
     * @return list<array{string, string, string, string}> name, kind, summary, installed path
     */
    private static function types(string $source, string $package): array
    {
        if (!is_dir($source)) {
            return [];
        }
        $types = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($source) + 1);
            if (str_starts_with($relative, 'Internal/') || str_contains($relative, '/Internal/')) {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            if (preg_match('/^namespace ([^;]+);/m', $code, $namespace) !== 1) {
                continue;
            }
            if (
                preg_match(
                    '/(\/\*\*(?:(?!\*\/).)*\*\/)\s*(?:#\[[^\n]*\]\s*)*(?:final\s+|abstract\s+|readonly\s+)*(class|interface|enum|trait)\s+(\w+)/s',
                    $code,
                    $match,
                ) !== 1
                && preg_match('/^(?:final\s+|abstract\s+|readonly\s+)*(class|interface|enum|trait)\s+(\w+)/m', $code, $bare) !== 1
            ) {
                continue;
            }
            $doc = $match[1] ?? '';
            $kind = $match[2] ?? $bare[1] ?? 'class';
            $name = $match[3] ?? $bare[2] ?? '';
            if ($name === '' || str_contains($doc, '@internal')) {
                continue;
            }
            $types[] = [$namespace[1] . '\\' . $name, $kind, self::summary($doc), $package . '/src/' . $relative];
        }
        usort($types, static fn (array $a, array $b): int => strcmp($a[0], $b[0]));

        return $types;
    }

    private static function summary(string $doc): string
    {
        $text = '';
        foreach (explode("\n", $doc) as $line) {
            $line = trim(preg_replace('/^\s*(\/\*\*|\*\/|\*)\s?/', '', $line) ?? '');
            if ($line === '' && $text !== '') {
                break;
            }
            if ($line === '' || str_starts_with($line, '@')) {
                continue;
            }
            $text .= ($text === '' ? '' : ' ') . $line;
        }
        $sentence = preg_match('/^(.+?[.!?])(\s|$)/', $text, $match) === 1 ? $match[1] : $text;

        return trim($sentence);
    }
}
