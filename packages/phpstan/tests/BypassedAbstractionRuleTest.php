<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Shirakaba\PHPStan\BypassedAbstractionRule;

/**
 * @extends RuleTestCase<BypassedAbstractionRule>
 */
final class BypassedAbstractionRuleTest extends RuleTestCase
{
    private const string TIP = 'See vendor/shirakaba/docs/fixes/shirakaba.bypassedAbstraction.md';

    /** @var list<string> */
    private array $allowed = [];

    protected function getRule(): Rule
    {
        return new BypassedAbstractionRule(['#/data/bypass/#'], ['#/data/bypass/wiring\.php$#'], $this->allowed);
    }

    public function testReportsBypassesOutsideTheWiring(): void
    {
        $this->analyse([__DIR__ . '/data/bypass/handlers.php', __DIR__ . '/data/bypass/wiring.php'], [
            ['getenv() bypasses the framework in application code; read configuration with Env in the wiring and pass the values in.', 9, self::TIP],
            [
                '$_SERVER bypasses the framework in application code; take what you need from the request, through an extractor such as #[Header].',
                10,
                self::TIP,
            ],
            ['header() bypasses the framework in application code; return a response value that carries the header.', 11, self::TIP],
            ['curl_init() bypasses the framework in application code; use the HTTP client from shirakaba/http-client.', 12, self::TIP],
            ['PDO bypasses the framework in application code; use Database from shirakaba/database, which leases connections per request.', 13, self::TIP],
            ['PDO bypasses the framework in application code; use Database from shirakaba/database, which leases connections per request.', 14, self::TIP],
            ['$_SESSION bypasses the framework in application code; use Session from shirakaba/session.', 15, self::TIP],
            ['exit bypasses the framework in application code; throw an exception or return a response, so the runtime can finish the request.', 16, self::TIP],
        ]);
    }

    public function testAllowsListedApis(): void
    {
        $this->allowed = ['getenv', '$_SERVER', 'header', 'curl_init', 'PDO', '$_SESSION', 'exit'];

        $this->analyse([__DIR__ . '/data/bypass/handlers.php'], []);
    }
}
