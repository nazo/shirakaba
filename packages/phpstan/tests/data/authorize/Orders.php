<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Authorize;

use Shirakaba\Auth\Permit;

final readonly class Orders
{
    /** @param Permit<Order, CancelOrder> $permit */
    public function __construct(Permit $permit) {}

    /** @param Permit<Order, CancelOrder> $permit */
    public static function cancel(Permit $permit, string $reason = ''): void {}

    /** @param Permit<Order, CancelOrder> $permit */
    public function cancelLater(string $reason, Permit $permit): void {}

    /** @param Permit<object, \Shirakaba\Auth\Policy> $permit */
    public static function audit(Permit $permit): void {}
}
