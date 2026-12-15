<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Shirakaba\PHPStan\PermitArgumentRule;

/**
 * @extends RuleTestCase<PermitArgumentRule>
 */
final class PermitArgumentRuleTest extends RuleTestCase
{
    private const string TIP = 'See vendor/shirakaba/docs/fixes/shirakaba.permitArgument.md';

    protected function getRule(): Rule
    {
        return new PermitArgumentRule($this->createReflectionProvider());
    }

    public function testAPermitOfAnUnknownPolicyCannotOpenAService(): void
    {
        $message = 'Argument $permit requires a permit of Shirakaba\PHPStan\Tests\Authorize\CancelOrder, but this permit does not say which policy allowed it; take it from #[Authorize(...)] on a method or function with @param Permit<Resource, Policy>, or from Permit::check().';
        $this->analyse([__DIR__ . '/data/authorize/calls.php'], [
            [$message, 12, self::TIP],
            [$message, 14, self::TIP],
            [$message, 15, self::TIP],
            [$message, 16, self::TIP],
        ]);
    }
}
