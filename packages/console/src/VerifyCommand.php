<?php

declare(strict_types=1);

namespace Shirakaba\Console;

use Closure;
use Shirakaba\Core\AppBuilder;
use Throwable;

/** Eager build, specification comparison and local analysis and tests. */
final readonly class VerifyCommand
{
    private const string LIMIT = 'Local checks only. CI compares verification conditions across commits. Passing does not prove tenant isolation or production behaviour.';

    /**
     * @param Closure(): AppBuilder $app
     * @param (Closure(AppBuilder): string)|null $specification
     * @param array<string, Closure(): list<string>> $extra more checks by name, run after the build,
     *                                                  each returning its problems (none passes),
     *                                                  such as 'schema' => fn () => SchemaCheck::entities(...)
     */
    public static function register(ConsoleBuilder $cli, string $root, Closure $app, ?Closure $specification = null, array $extra = []): void
    {
        $cli->command(
            'verify',
            static function (
                Output $output,
                #[Option('text, json, sarif or github')] string $format = 'text',
            ) use ($root, $app, $specification, $extra): int {
                if (!in_array($format, ['text', 'json', 'sarif', 'github'], true)) {
                    throw new UsageError('Expected text, json, sarif or github.');
                }
                $checks = [];
                try {
                    $builder = $app();
                    $builder->build();
                    $checks['build'] = ['passed', 'All declared routes, eager planning'];
                } catch (Throwable $error) {
                    $checks['build'] = ['failed', self::cause($error)];
                }
                foreach ($extra as $name => $check) {
                    try {
                        $problems = $check();
                        $checks[$name] = $problems === [] ? ['passed', 'No problems'] : ['failed', implode("\n", $problems)];
                    } catch (Throwable $error) {
                        $checks[$name] = ['failed', self::cause($error)];
                    }
                }
                if ($checks['build'][0] === 'passed' && $specification !== null && isset($builder)) {
                    try {
                        $spec = $specification($builder);
                        $same = is_file($root . '/openapi.json') && file_get_contents($root . '/openapi.json') === $spec;
                        $checks['openapi'] = [$same ? 'passed' : 'failed', $same ? 'Matches openapi.json' : 'Review the generated API against openapi.json'];
                    } catch (Throwable $error) {
                        $checks['openapi'] = ['failed', self::cause($error)];
                    }
                } else {
                    $checks['openapi'] = ['skipped', 'No specification generator or build failed'];
                }

                foreach ([
                    'phpstan' => ['analyse', '--no-progress', '--memory-limit=1G'],
                    'phpunit' => ['--no-progress', '--colors=never', '--fail-on-empty-test-suite', '--fail-on-skipped'],
                ] as $tool => $args) {
                    $bin = 'vendor/bin/' . $tool;
                    if (!is_file($root . '/' . $bin)) {
                        $checks[$tool] = ['skipped', 'Missing ' . $bin];
                        continue;
                    }
                    $log = tmpfile();
                    if ($log === false) {
                        $checks[$tool] = ['failed', 'Cannot capture output'];
                        continue;
                    }
                    try {
                        $process = proc_open([PHP_BINARY, $bin, ...$args], [1 => $log, 2 => $log], $pipes, $root);
                        if (!is_resource($process)) {
                            $checks[$tool] = ['failed', 'Could not start ' . $bin];
                            continue;
                        }
                        $status = proc_close($process);
                        rewind($log);
                        $checks[$tool] = [$status === 0 ? 'passed' : 'failed', trim((string) stream_get_contents($log))];
                    } finally {
                        fclose($log);
                    }
                }
                $output->line(self::render($checks, $format));
                return array_any($checks, static fn (array $check): bool => $check[0] !== 'passed') ? 1 : 0;
            },
            'Check routes, specification, analysis and tests.',
        );
    }

    private static function cause(Throwable $error): string
    {
        $messages = [];
        do {
            array_unshift($messages, $error->getMessage());
        } while (($error = $error->getPrevious()) !== null);
        return implode("\n", $messages);
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /** @param array<string, array{string,string}> $checks */
    private static function render(array $checks, string $format): string
    {
        $report = ['scope' => 'application', 'limits' => self::LIMIT, 'checks' => []];
        $lines = [$format === 'github' ? '::notice::' . self::LIMIT : self::LIMIT];
        $results = [];
        foreach ($checks as $name => [$status, $detail]) {
            $report['checks'][$name] = compact('status', 'detail');
            $text = "$name [$status] $detail";
            $level = match ($status) {
                'passed' => 'note',
                'skipped' => 'warning',
                default => 'error',
            };
            $results[] = ['ruleId' => $name, 'level' => $level, 'message' => ['text' => $text]];
            $lines[] = $format === 'github'
                ? '::' . ($level === 'note' ? 'notice' : $level) . '::' . strtr($text, ['%' => '%25', "\r" => '%0D', "\n" => '%0A'])
                : $text;
        }
        return match ($format) {
            'json' => self::json($report),
            'sarif' => self::json([
                'version' => '2.1.0',
                'runs' => [[
                    'tool' => ['driver' => ['name' => 'Shirakaba verify']],
                    'properties' => $report,
                    'results' => $results,
                ]],
            ]),
            default => implode("\n", $lines),
        };
    }
}
