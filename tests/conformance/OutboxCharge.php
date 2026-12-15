<?php

declare(strict_types=1);

namespace Shirakaba\Conformance\Tests;

use Shirakaba\Json\JsonDto;

/**
 * The job of OutboxModelTest: charge one order.
 */
#[JsonDto]
final readonly class OutboxCharge
{
    public function __construct(
        public int $order,
    ) {}
}
