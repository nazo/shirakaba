<?php

declare(strict_types=1);

namespace Shirakaba\Auth\Tests\Data;

use Shirakaba\Auth\Permit;
use Shirakaba\Auth\Tests\Fixtures\EditOrder;
use Shirakaba\Auth\Tests\Fixtures\Member;
use Shirakaba\Auth\Tests\Fixtures\Order;

use function PHPStan\Testing\assertType;

function permit(Member $member, Order $order): void
{
    $permit = Permit::check(new EditOrder(), $member, $order);
    assertType('Shirakaba\Auth\Permit<Shirakaba\Auth\Tests\Fixtures\Order, Shirakaba\Auth\Tests\Fixtures\EditOrder>', $permit);
    assertType(Order::class, $permit->resource);
}
