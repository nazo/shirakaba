<?php

declare(strict_types=1);

namespace Shirakaba\Auth\Tests\Fixtures;

use Shirakaba\Auth\Policy;
use Shirakaba\Core\Scope\RequestScope;

/**
 * Members see their tenant's orders; only administrators edit them.
 *
 */
final readonly class EditOrder implements Policy
{
    public function find(string $key, object $principal, RequestScope $scope): ?Order
    {
        $order = $scope->get(Orders::class)->orders[$key] ?? null;

        return $principal instanceof Member && $order !== null && $order->tenant === $principal->tenant ? $order : null;
    }

    public function allows(object $principal, object $resource): bool
    {
        return $principal instanceof Member && $resource instanceof Order && $principal->admin;
    }
}
