<?php

declare(strict_types=1);

namespace Shirakaba\Auth;

use Shirakaba\Core\Extraction\ArgumentResolver;
use Shirakaba\Core\Extraction\Exchange;
use Shirakaba\Core\Http\HttpFailure;
use Shirakaba\Core\InvalidApplication;

/**
 * Runs #[Authorize]. A plain serialisable object, so build plans can be cached (design/04-routing-and-handlers.md).
 *
 * @internal
 */
final readonly class AuthorizeResolver implements ArgumentResolver
{
    /**
     * @param class-string<Policy> $policy
     * @param string|null $resource the parameter's class, or null for a Permit
     */
    public function __construct(
        private string $policy,
        private string $key,
        private ?string $resource,
        private string $realm,
    ) {}

    public function resolve(Exchange $exchange): object
    {
        $principal = $exchange->scope->find(Authentication::class)->principal
            ?? throw HttpFailure::unauthorized(BearerAuthentication::challenge($this->realm), 'Authentication is required.');
        $policy = new $this->policy();
        $key = $exchange->routeParameters[$this->key] ?? '';
        $found = $policy->find($key, $principal, $exchange->scope) ?? throw new HttpFailure(404, 'The requested resource was not found.');
        $permit = Permit::check($policy, $principal, $found);
        if ($this->resource === null) {
            return $permit;
        }

        return $found instanceof $this->resource
            ? $found
            : throw new InvalidApplication(sprintf(
                'The policy %s found a %s, not the %s the handler takes.',
                $this->policy,
                get_debug_type($found),
                $this->resource,
            ));
    }
}
