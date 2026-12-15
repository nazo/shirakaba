<?php

declare(strict_types=1);

namespace Shirakaba\Auth;

use Shirakaba\Core\Scope\RequestScope;

/**
 * Decides whether a principal may perform one operation on one resource (design/09-security.md).
 * Write one class per operation, such as EditOrder. #[Authorize(EditOrder::class)] runs it before
 * the handler; Permit::check() runs it in code. A policy is built with `new` and no arguments, and
 * takes the services it needs from the request scope it is given, as TokenVerifier does.
 *
 * The principal is whatever authenticated the request, so a policy checks its class first;
 * PHPStan reports a property read on `object` that skipped the check:
 *
 *     final readonly class EditOrder implements Policy
 *     {
 *         public function find(string $key, object $principal, RequestScope $scope): ?Order
 *         {
 *             return $principal instanceof Member ? new Orders(...)->find($key, $principal->tenant) : null;
 *         }
 *
 *         public function allows(object $principal, object $resource): bool
 *         {
 *             return $principal instanceof Member && $resource instanceof Order && $principal->isAdmin;
 *         }
 *     }
 */
interface Policy
{
    /**
     * Loads the resource a route key names, within what the principal may see, such as its
     * tenant. Null answers 404, so another tenant's resource looks the same as a missing one;
     * return null for a principal the policy does not know.
     */
    public function find(string $key, object $principal, RequestScope $scope): ?object;

    /**
     * Whether the principal may perform the operation on the resource; false answers 403.
     */
    public function allows(object $principal, object $resource): bool;
}
