<?php

declare(strict_types=1);

namespace Shirakaba\Conformance\Tests;

use PHPUnit\Framework\TestCase;

final class SafetyContractsTest extends TestCase
{
    public function testOnlyTheMarkedCallsFailAnalysis(): void
    {
        $fixture = __DIR__ . '/safety.php.dist';
        $expected = [];
        $lines = file($fixture);
        self::assertIsArray($lines);
        foreach ($lines as $index => $line) {
            if (preg_match('~// ([a-z.]+)$~', trim($line), $match) === 1) {
                $expected[] = [$index + 1, $match[1]];
            }
        }
        self::assertNotSame([], $expected);

        $process = proc_open(
            [
                PHP_BINARY,
                'vendor/bin/phpstan',
                'analyse',
                '-c',
                'packages/phpstan/extension.neon',
                '-l',
                'max',
                '--no-progress',
                '--error-format=json',
                $fixture,
            ],
            [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
            dirname(__DIR__, 2),
        );
        self::assertIsResource($process);
        self::assertArrayHasKey(1, $pipes);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        self::assertIsString($output);
        self::assertSame(1, proc_close($process), $output);
        /** @var array{errors: list<string>, files: array<string, array{messages: list<array{line: int, identifier: string}>}>} $report */
        $report = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([], $report['errors']);
        self::assertSame([$fixture], array_keys($report['files']));
        $actual = [];
        $file = $report['files'][$fixture] ?? self::fail($output);
        foreach ($file['messages'] as $message) {
            $actual[] = [$message['line'], $message['identifier']];
        }
        self::assertSame($expected, $actual);
    }
}
