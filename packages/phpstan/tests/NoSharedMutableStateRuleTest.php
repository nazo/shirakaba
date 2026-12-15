<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Shirakaba\PHPStan\Internal\PackageSource;
use Shirakaba\PHPStan\NoSharedMutableStateRule;

/**
 * @extends RuleTestCase<NoSharedMutableStateRule>
 */
final class NoSharedMutableStateRuleTest extends RuleTestCase
{
    private const string TIP = 'See vendor/shirakaba/docs/fixes/shirakaba.sharedMutableState.md';

    protected function getRule(): Rule
    {
        return new NoSharedMutableStateRule(new PackageSource(['#/packages/[^/]+/src/#']));
    }

    public function testReportsStaticPropertiesGlobalsAndStaticVariables(): void
    {
        $this->analyse([__DIR__ . '/data/packages/demo/src/SharedState.php'], [
            [
                'Static property $counter outlives the request in long-running processes; use a constant or request scope (design/03-runtimes-and-scopes.md).',
                9,
                self::TIP,
            ],
            ['The global statement shares state between requests (design/03-runtimes-and-scopes.md).', 17, self::TIP],
            ['Static variables outlive the request in long-running processes (design/03-runtimes-and-scopes.md).', 18, self::TIP],
        ]);
    }

    public function testIgnoresCodeOutsidePackageSources(): void
    {
        $this->analyse([__DIR__ . '/data/tests/OutsideSource.php'], []);
    }
}
