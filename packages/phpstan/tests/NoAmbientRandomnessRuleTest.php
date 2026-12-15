<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Shirakaba\PHPStan\Internal\PackageSource;
use Shirakaba\PHPStan\NoAmbientRandomnessRule;

/** @extends RuleTestCase<NoAmbientRandomnessRule> */
final class NoAmbientRandomnessRuleTest extends RuleTestCase
{
    private const string TIP = 'See vendor/shirakaba/docs/fixes/shirakaba.ambientRandomness.md';

    protected function getRule(): Rule
    {
        return new NoAmbientRandomnessRule(new PackageSource(['#/packages/demo/src/#']));
    }

    public function testReportsGlobalFunctionsIncludingImports(): void
    {
        $suffix = '() uses ambient randomness. Inject Random\Randomizer instead.';
        $this->analyse([__DIR__ . '/data/packages/demo/src/AmbientRandomness.php'], [
            ['random_int' . $suffix, 11, self::TIP],
            ['mt_rand' . $suffix, 12, self::TIP],
            ['random_bytes' . $suffix, 13, self::TIP],
            ['shuffle' . $suffix, 15, self::TIP],
        ]);
    }
}
