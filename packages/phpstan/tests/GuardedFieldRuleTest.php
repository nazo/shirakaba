<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Shirakaba\PHPStan\GuardedFieldRule;
use Shirakaba\PHPStan\Internal\AuthorizedValueCollector;
use Shirakaba\PHPStan\Internal\FunctionCollector;
use Shirakaba\PHPStan\Internal\GuardCollector;
use Shirakaba\PHPStan\Internal\GuardedChangeCollector;

/**
 * @extends RuleTestCase<GuardedFieldRule>
 */
final class GuardedFieldRuleTest extends RuleTestCase
{
    private const string TIP = 'See vendor/shirakaba/docs/fixes/shirakaba.guardedField.md';

    protected function getRule(): Rule
    {
        return new GuardedFieldRule();
    }

    protected function getCollectors(): array
    {
        return [new GuardCollector(), new AuthorizedValueCollector(), new GuardedChangeCollector(), new FunctionCollector()];
    }

    public function testReportsGuardedFieldsChangedWithoutThePolicy(): void
    {
        $message = 'This changes status of Shirakaba\PHPStan\Tests\Guards\Order, which only Shirakaba\PHPStan\Tests\Guards\CancelOrder may change (#[Guards]), on an entity that did not come through that policy; take it from #[Authorize(CancelOrder::class)] or from the resource of a Permit of that policy.';

        $this->analyse(
            [
                __DIR__ . '/data/guards/changes.php',
                __DIR__ . '/data/guards/Order.php',
                __DIR__ . '/data/guards/CancelOrder.php',
                __DIR__ . '/data/guards/RenameOrder.php',
            ],
            [
                [$message, 34, self::TIP],
                [$message, 47, self::TIP],
                [$message, 52, self::TIP],
                [$message, 66, self::TIP],
            ],
        );
    }

    public function testIsOffWithoutGuards(): void
    {
        $this->analyse([__DIR__ . '/data/guards/changes.php', __DIR__ . '/data/guards/Order.php', __DIR__ . '/data/guards/RenameOrder.php'], []);
    }
}
