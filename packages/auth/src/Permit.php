<?php

declare(strict_types=1);

namespace Shirakaba\Auth;

use Shirakaba\Core\Http\HttpFailure;

/**
 * Proof that a policy allowed an operation on a resource (design/09-security.md). Only check()
 * creates one, after running the policy, so a service that takes `Permit<Order, EditOrder>`
 * cannot be called without that check; PHPStan's generics enforce the types.
 *
 *     public function rename(Permit $permit, string $name): void   // @param Permit<Order, EditOrder> $permit
 *
 * @template-covariant TResource of object
 * @template-covariant TPolicy of Policy
 */
final readonly class Permit
{
    /**
     * @param TResource $resource
     * @param class-string<TPolicy> $policy
     */
    private function __construct(
        public object $resource,
        public string $policy,
    ) {}

    /**
     * Runs the policy and returns the permit, or answers 403.
     *
     * @template TCheckedResource of object
     * @template TCheckedPolicy of Policy
     * @param TCheckedPolicy $policy
     * @param TCheckedResource $resource
     * @return self<TCheckedResource, TCheckedPolicy>
     * @throws HttpFailure 403 when the policy refuses
     */
    public static function check(Policy $policy, object $principal, object $resource): self
    {
        if (!$policy->allows($principal, $resource)) {
            throw HttpFailure::forbidden('This principal may not perform this operation.');
        }

        return new self($resource, $policy::class);
    }
}
