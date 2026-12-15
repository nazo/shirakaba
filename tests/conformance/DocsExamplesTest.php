<?php

declare(strict_types=1);

namespace Shirakaba\Conformance\Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every example that `api example` shows (packages/docs/examples) runs against the packages.
 * An example may use any package, so it runs here, where all of them are installed.
 */
#[CoversNothing]
final class DocsExamplesTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function examples(): iterable
    {
        $files = glob(dirname(__DIR__, 2) . '/packages/docs/examples/*.php');
        self::assertIsArray($files);
        foreach ($files as $file) {
            yield basename($file, '.php') => [$file];
        }
    }

    #[DataProvider('examples')]
    public function testRuns(string $file): void
    {
        $autoload = dirname(__DIR__, 2) . '/vendor/autoload.php';
        $command = [PHP_BINARY, '-d', 'display_errors=stderr', '-r', sprintf('require %s; require %s;', var_export($autoload, true), var_export($file, true))];
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $stdout = $pipes[1] ?? null;
        $stderr = $pipes[2] ?? null;
        self::assertIsResource($stdout);
        self::assertIsResource($stderr);
        $output = stream_get_contents($stdout) . stream_get_contents($stderr);
        fclose($stdout);
        fclose($stderr);

        self::assertSame(0, proc_close($process), $output);
    }
}
