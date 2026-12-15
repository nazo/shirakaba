<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Authorize;

use Shirakaba\Auth\Permit;

/** @param Permit<Order, CancelOrder> $cancel */
function calls(Permit $untyped, Permit $cancel, Orders $orders, Order $order, Member $member): void
{
    Orders::cancel($untyped);
    Orders::cancel($cancel);
    $orders->cancelLater('late', $untyped);
    $orders->cancelLater(permit: $untyped, reason: 'late');
    new Orders($untyped);
    Orders::cancel(Permit::check(new CancelOrder(), $member, $order));
    Orders::audit($untyped);
}
