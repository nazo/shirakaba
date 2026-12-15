<?php

declare(strict_types=1);

namespace Shirakaba\Time\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Shirakaba\Time\FrozenClock;
use Shirakaba\Time\Ids;

#[CoversClass(Ids::class)]
final class IdsTest extends TestCase
{
    public function testSeedAndTimeDetermineBothFormats(): void
    {
        $clock = new FrozenClock('@0');
        $first = new Ids($clock, new Randomizer(new Mt19937(42)));
        $second = new Ids($clock, new Randomizer(new Mt19937(42)));
        $uuid = $first->uuidV7();
        self::assertSame($uuid, $second->uuidV7());
        self::assertMatchesRegularExpression('/^00000000-0000-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid);
        $clock->sleep(1000);
        $ulid = $first->ulid();
        self::assertSame($ulid, $second->ulid());
        self::assertMatchesRegularExpression('/^0000000001[0-9A-HJKMNP-TV-Z]{16}$/', $ulid);
    }
}
