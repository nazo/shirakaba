<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Guards;

use Closure;
use Shirakaba\Auth\Authorize;
use Shirakaba\Auth\Permit;
use Shirakaba\Database\Reader;
use Shirakaba\Database\Writer;
use Shirakaba\Orm\Entities;

final readonly class Changes
{
    /** @param Permit<Order, CancelOrder> $permit */
    public static function cancel(#[Authorize(CancelOrder::class)] Permit $permit, Writer $db): Order
    {
        $order = $permit->resource;

        return Entities::update(Entities::change($order, ['status' => 'cancelled']), $db);
    }

    /** @param Permit<Order, CancelOrder> $permit */
    public static function direct(Permit $permit): Order
    {
        return Entities::change($permit->resource, ['status' => 'cancelled']);
    }

    public static function loaded(Reader $db, int $id): Order
    {
        $order = Entities::get(Order::class, $id, $db);

        return Entities::change($order, ['status' => 'cancelled']);
    }

    public static function unguarded(Reader $db, int $id): Order
    {
        $order = Entities::get(Order::class, $id, $db);

        return Entities::change($order, ['title' => 'New']);
    }

    /** @param Permit<Order, RenameOrder> $permit */
    public static function otherPolicy(Permit $permit): Order
    {
        return Entities::change($permit->resource, ['title' => 'New', 'status' => 'cancelled']);
    }

    public static function patched(Writer $db): int
    {
        return Entities::patch(Order::class, 1, ['status' => 'cancelled'], $db);
    }

    /** @param Permit<Order, CancelOrder> $permit */
    public static function patchedWithPermit(Permit $permit, Writer $db): int
    {
        return Entities::patch(Order::class, $permit->resource->id, ['status' => 'cancelled'], $db);
    }

    /** @return list<Closure> */
    public static function routes(): array
    {
        return [
            static fn (#[Authorize(CancelOrder::class)] Order $order): Order => Entities::change($order, ['status' => 'cancelled']),
            static fn (Order $order): Order => Entities::change($order, ['status' => 'cancelled']),
        ];
    }
}
