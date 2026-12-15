<?php

declare(strict_types=1);

namespace Shirakaba\Console\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shirakaba\Console\ConsoleBuilder;
use Shirakaba\Console\Testing\ConsoleTester;
use Shirakaba\Console\VerifyCommand;
use Shirakaba\Core\AppBuilder;
use Shirakaba\Core\Http\Text;

#[CoversClass(VerifyCommand::class)]
final class VerifyCommandTest extends TestCase
{
    /**
     * @param list<string> $problems
     * @return array<mixed>
     */
    private static function verify(array $problems): array
    {
        $app = static function (): AppBuilder {
            $app = new AppBuilder();
            $app->get('/health', static fn (): Text => new Text('ok'))->public();

            return $app;
        };
        $cli = new ConsoleBuilder('app');
        // An empty root: PHPStan and PHPUnit are skipped, so only the build and the extra check decide.
        VerifyCommand::register($cli, sys_get_temp_dir() . '/shirakaba-verify-' . getmypid(), $app, extra: ['schema' => static fn (): array => $problems]);
        $result = new ConsoleTester($cli->build())->run('verify', '--format=json');
        $report = json_decode($result->output, true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($report);
        self::assertIsArray($report['checks'] ?? null);

        return $report['checks'];
    }

    public function testRunsExtraChecksAfterTheBuild(): void
    {
        self::assertSame(['status' => 'passed', 'detail' => 'No problems'], self::verify([])['schema'] ?? null);
        self::assertSame(
            ['status' => 'failed', 'detail' => "Order: column \"status\" is INTEGER\nPayment: table \"payments\" does not exist."],
            self::verify(['Order: column "status" is INTEGER', 'Payment: table "payments" does not exist.'])['schema'] ?? null,
        );
    }
}
