<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Shirakaba\PHPStan\AuthorizePermitRule;

/**
 * @extends RuleTestCase<AuthorizePermitRule>
 */
final class AuthorizePermitRuleTest extends RuleTestCase
{
    private const string TIP = 'See vendor/shirakaba/docs/fixes/shirakaba.authorizePermit.md';

    protected function getRule(): Rule
    {
        return new AuthorizePermitRule($this->createReflectionProvider());
    }

    public function testThePermitTypeMustNameThePolicyThatRuns(): void
    {
        $policy = 'Shirakaba\PHPStan\Tests\Authorize\CancelOrder';
        $message =
            '#[Authorize(CancelOrder::class)] gives $permit a permit of '
            . $policy
            . ', but its type names %s; declare it as Permit<Resource, CancelOrder> in its @param.';
        $closure = '#[Authorize(CancelOrder::class)] gives $permit a permit, but a closure cannot declare its type, so services would accept it as a permit of any policy; make the handler a method or a function with @param Permit<Resource, CancelOrder>.';
        $this->analyse([__DIR__ . '/data/authorize/Handlers.php', __DIR__ . '/data/authorize/closures.php'], [
            [$closure, 12, self::TIP],
            [$closure, 13, self::TIP],
            [sprintf($message, 'Shirakaba\PHPStan\Tests\Authorize\EditOrder'), 16, self::TIP],
        ]);
    }
}
