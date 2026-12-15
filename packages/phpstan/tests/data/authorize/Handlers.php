<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Authorize;

use Shirakaba\Auth\Authorize;
use Shirakaba\Auth\Permit;

final readonly class Handlers
{
    /** @param Permit<Order, CancelOrder> $permit */
    public function matches(#[Authorize(CancelOrder::class)] Permit $permit): void {}

    /** @param Permit<Order, EditOrder> $permit */
    public function names(#[Authorize(CancelOrder::class)] Permit $permit): void {}

    public function resource(#[Authorize(CancelOrder::class)] Order $order): void {}
}
