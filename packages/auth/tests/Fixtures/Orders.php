<?php

declare(strict_types=1);

namespace Shirakaba\Auth\Tests\Fixtures;

/**
 * Stands for the request's data access, which a policy takes from the request scope.
 */
final readonly class Orders
{
    /**
     * @param array<array-key, Order> $orders
     */
    public function __construct(
        public array $orders,
    ) {}
}
