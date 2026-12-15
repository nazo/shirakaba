<?php

declare(strict_types=1);

namespace Shirakaba\Auth\Tests;

use PHPStan\Testing\TypeInferenceTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A Permit carries the resource and the policy in its type, so a service that takes
 * Permit<Order, EditOrder> refuses one from another policy in analysis.
 */
#[CoversNothing]
final class PermitTypesTest extends TypeInferenceTestCase
{
    /**
     * @return iterable<mixed>
     */
    public static function asserts(): iterable
    {
        yield from self::gatherAssertTypes(__DIR__ . '/data/permit.php');
    }

    #[DataProvider('asserts')]
    public function testFileAsserts(string $assertType, string $file, mixed ...$args): void
    {
        $this->assertFileAsserts($assertType, $file, ...$args);
    }
}
