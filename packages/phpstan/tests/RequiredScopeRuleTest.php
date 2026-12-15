<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Shirakaba\PHPStan\RequiredScopeRule;

/**
 * @extends RuleTestCase<RequiredScopeRule>
 */
final class RequiredScopeRuleTest extends RuleTestCase
{
    private const string TIP = 'See vendor/shirakaba/docs/fixes/shirakaba.requiredScope.md';

    protected function getRule(): Rule
    {
        return new RequiredScopeRule();
    }

    public function testReportsCallsThatCannotHaveTheScope(): void
    {
        $board = 'Shirakaba\PHPStan\Tests\Scopes\Board';
        $card = 'Shirakaba\PHPStan\Tests\Scopes\Card';
        $scope = 'Shirakaba\PHPStan\Tests\Scopes\InOrganization';
        $this->analyse([__DIR__ . '/data/scopes/queries.php'], [
            [
                sprintf(
                    '%s requires the scope %s (#[RequiredScope]); pass ->scoped(new InOrganization(...)) in the query, or ->withoutScope(InOrganization::class) in a path listed in shirakaba.unscopedPaths.',
                    $board,
                    $scope,
                ),
                18,
                self::TIP,
            ],
            [
                sprintf(
                    '%s requires the scope %s (#[RequiredScope]); pass ->scoped(new InOrganization(...)) in the query, or ->withoutScope(InOrganization::class) in a path listed in shirakaba.unscopedPaths.',
                    $board,
                    $scope,
                ),
                20,
                self::TIP,
            ],
            [
                sprintf(
                    '%s requires the scope %s (#[RequiredScope]); pass it in $scopes: Entities::get(..., scopes: [new InOrganization(...)]).',
                    $board,
                    $scope,
                ),
                23,
                self::TIP,
            ],
            [
                sprintf(
                    '%s requires the scope %s (#[RequiredScope]); pass it in $scopes: Entities::delete(..., scopes: [new InOrganization(...)]).',
                    $board,
                    $scope,
                ),
                26,
                self::TIP,
            ],
            [
                sprintf(
                    '%s requires the scope %s (#[RequiredScope]); pass it in $scopes: Entities::insert(..., scopes: [new InOrganization(...)]).',
                    $board,
                    $scope,
                ),
                28,
                self::TIP,
            ],
            [
                sprintf(
                    '%s requires the scope %s (#[RequiredScope]); pass it in $scopes: Entities::load(..., scopes: [new InOrganization(...)]).',
                    $card,
                    $scope,
                ),
                30,
                self::TIP,
            ],
            [
                sprintf(
                    '%s requires the scope %s (#[RequiredScope]); pass ->scoped(new InOrganization(...)) in the query, or ->withoutScope(InOrganization::class) in a path listed in shirakaba.unscopedPaths.',
                    $board,
                    $scope,
                ),
                34,
                self::TIP,
            ],
        ]);
    }
}
