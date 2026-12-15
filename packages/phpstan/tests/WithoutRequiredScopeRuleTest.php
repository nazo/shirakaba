<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Shirakaba\PHPStan\WithoutRequiredScopeRule;

/**
 * @extends RuleTestCase<WithoutRequiredScopeRule>
 */
final class WithoutRequiredScopeRuleTest extends RuleTestCase
{
    private const string TIP = 'See vendor/shirakaba/docs/fixes/shirakaba.withoutRequiredScope.md';

    /** @var list<string> */
    private array $unscopedPaths = [];

    protected function getRule(): Rule
    {
        return new WithoutRequiredScopeRule($this->createReflectionProvider(), $this->unscopedPaths);
    }

    public function testReportsRequiredScopesSwitchedOff(): void
    {
        $this->analyse([__DIR__ . '/data/scopes/without.php'], [
            [self::message('Board'), 13, self::TIP],
            [self::message('Card'), 15, self::TIP],
        ]);
    }

    public function testAllowsUnscopedPaths(): void
    {
        $this->unscopedPaths = ['#/data/scopes/without\.php$#'];

        $this->analyse([__DIR__ . '/data/scopes/without.php'], []);
    }

    private static function message(string $entity): string
    {
        return sprintf(
            'withoutScope(InOrganization::class) switches off the scope Shirakaba\PHPStan\Tests\Scopes\%s requires (#[RequiredScope]); pass ->scoped(new InOrganization(...)), or move code that must reach every tenant to a path in shirakaba.unscopedPaths.',
            $entity,
        );
    }
}
