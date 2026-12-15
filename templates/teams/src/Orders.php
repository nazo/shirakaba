<?php

declare(strict_types=1);

namespace Teams;

use Shirakaba\Auth\Permit;
use Shirakaba\Database\Writer;
use Shirakaba\Orm\Entities;

/**
 * Changes to orders. Cancelling takes a permit, so it cannot run without CancelOrder.
 */
final readonly class Orders
{
    /**
     * @param Permit<Order, CancelOrder> $permit
     */
    public static function cancel(Permit $permit, Writer $db): Order
    {
        $order = $permit->resource;

        return Entities::update(Entities::change($order, ['status' => 'cancelled']), $db, scopes: [new InOrganisation($order->organisation)]);
    }
}
