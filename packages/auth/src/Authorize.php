<?php

declare(strict_types=1);

namespace Shirakaba\Auth;

use Attribute;
use ReflectionClass;
use ReflectionNamedType;
use Shirakaba\Core\Description\DescribesParameter;
use Shirakaba\Core\Description\MixedType;
use Shirakaba\Core\Description\ParameterDescription;
use Shirakaba\Core\Extraction\ArgumentResolver;
use Shirakaba\Core\Extraction\HandlerParameter;
use Shirakaba\Core\Extraction\RequiresIdentity;
use Shirakaba\Core\InvalidApplication;

/**
 * Loads the resource a route key names and runs a policy on it before the handler
 * (design/09-security.md):
 *
 *     $app->patch('/orders/{id}', static fn (#[Authorize(EditOrder::class)] Order $order, ...) => ...);
 *     $app->patch('/orders/{id}', static fn (#[Authorize(EditOrder::class)] Permit $permit, ...) => ...);
 *
 * Without a principal the request is a 401; a resource the policy cannot find, or a principal
 * it does not know, is a 404, and a refusal a 403. The parameter is the resource, or a Permit to
 * hand to services. It requires a principal, so it also declares the route's access, and the
 * policy is part of the route's description.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Authorize implements RequiresIdentity, DescribesParameter
{
    public const string SOURCE = 'authorize';

    /**
     * @param class-string<Policy> $policy
     * @param string $key the route parameter that names the resource
     * @param string $realm the realm of the WWW-Authenticate challenge
     */
    public function __construct(
        public string $policy,
        public string $key = 'id',
        public string $realm = 'api',
    ) {}

    public function plan(HandlerParameter $parameter): ArgumentResolver
    {
        if (!is_subclass_of($this->policy, Policy::class)) {
            throw new InvalidApplication(sprintf(
                '%s: #[Authorize] needs a class implementing %s, got %s.',
                $parameter->describe(),
                Policy::class,
                $this->policy,
            ));
        }
        $constructor = new ReflectionClass($this->policy)->getConstructor();
        if ($constructor !== null && $constructor->getNumberOfRequiredParameters() > 0) {
            throw new InvalidApplication(sprintf(
                '%s: the policy %s must be constructible without arguments; take services from the request scope.',
                $parameter->describe(),
                $this->policy,
            ));
        }
        if (!in_array($this->key, $parameter->routeParameters, true)) {
            throw new InvalidApplication(sprintf(
                '%s: #[Authorize] reads the route parameter {%s}, which the route does not have.',
                $parameter->describe(),
                $this->key,
            ));
        }
        $type = $parameter->reflection->getType();
        if (!$type instanceof ReflectionNamedType || $type->isBuiltin() || $type->allowsNull()) {
            throw new InvalidApplication(sprintf('%s: #[Authorize] needs a non-nullable class type: the resource, or Permit.', $parameter->describe()));
        }
        $class = $type->getName();

        return new AuthorizeResolver($this->policy, $this->key, $class === Permit::class ? null : $class, $this->realm);
    }

    public function describe(HandlerParameter $parameter): ParameterDescription
    {
        return new ParameterDescription(self::SOURCE, $this->policy, $parameter->name(), new MixedType(), required: true);
    }
}
