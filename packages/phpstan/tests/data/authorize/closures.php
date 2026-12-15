<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Authorize;

use Shirakaba\Auth\Authorize;
use Shirakaba\Auth\Permit;

function closures(): void
{
    $wrong = /** @param Permit<Order, EditOrder> $permit */ static function (#[Authorize(policy: CancelOrder::class)] Permit $permit): void {};
    $right = /** @param Permit<Order, CancelOrder> $permit */ static fn (#[Authorize(CancelOrder::class)] Permit $permit): null => null;
}
