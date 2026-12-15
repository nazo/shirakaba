<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Shirakaba\PHPStan\NoAmbientClockRule;

/**
 * @extends RuleTestCase<NoAmbientClockRule>
 */
final class NoAmbientClockRuleTest extends RuleTestCase
{
    /** @var list<string> */
    private array $patterns = ['#/packages/[^/]+/src/#'];

    private const string TIP = 'See vendor/shirakaba/docs/fixes/shirakaba.ambientClock.md';

    protected function getRule(): Rule
    {
        return new NoAmbientClockRule($this->patterns);
    }

    public function testReportsWallClockReadsOutsideClocks(): void
    {
        $suffix = ' reads the wall clock; ask a Psr\Clock\ClockInterface instead.';
        $this->analyse([__DIR__ . '/data/packages/demo/src/AmbientClock.php'], [
            ['time()' . $suffix, 14, self::TIP],
            ['microtime()' . $suffix, 15, self::TIP],
            ['date()' . $suffix, 16, self::TIP],
            ['strtotime()' . $suffix, 17, self::TIP],
            ['new DateTimeImmutable()' . $suffix, 18, self::TIP],
            ['new DateTime()' . $suffix, 19, self::TIP],
            ['date_create_immutable()' . $suffix, 20, self::TIP],
            ['new DateTimeImmutable()' . $suffix, 21, self::TIP],
        ]);
    }

    public function testIsOffWithoutPaths(): void
    {
        $this->patterns = [];
        $this->analyse([__DIR__ . '/data/packages/demo/src/AmbientClock.php'], []);
    }
}
