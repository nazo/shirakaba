<?php

declare(strict_types=1);

namespace Shirakaba\Auth;

use Attribute;
use ReflectionNamedType;
use Shirakaba\Core\Description\DescribesParameter;
use Shirakaba\Core\Description\MixedType;
use Shirakaba\Core\Description\ParameterDescription;
use Shirakaba\Core\Extraction\ArgumentResolver;
use Shirakaba\Core\Extraction\HandlerParameter;
use Shirakaba\Core\Extraction\RequiresIdentity;
use Shirakaba\Core\InvalidApplication;

/**
 * Requires an authenticated principal of the parameter's type:
 * `#[Authenticated] User $user`. Without one the request is a 401; a nullable parameter
 * makes authentication optional. A principal of another type is a 403.
 *
 * `via` names the authentication mechanism the route accepts, for applications with several
 * (design/09-security.md): `#[Authenticated(via: 'partners')] Partner $partner` answers 401 to
 * a principal that another mechanism, such as the session, authenticated.
 */
#[Attribute(Attribute::TARGET_PARAMETER)]
final readonly class Authenticated implements RequiresIdentity, DescribesParameter
{
    public const string SOURCE = 'bearer';

    /**
     * @param string $realm the realm of the WWW-Authenticate challenge
     * @param string|null $via the name of the only mechanism accepted; null accepts any
     */
    public function __construct(
        public string $realm = 'api',
        public ?string $via = null,
    ) {}

    public function plan(HandlerParameter $parameter): ArgumentResolver
    {
        [$class, $optional] = $this->type($parameter);
        $realm = $this->realm;

        return new AuthenticatedResolver($class, $optional, $realm, $this->via);
    }

    public function describe(HandlerParameter $parameter): ParameterDescription
    {
        [, $optional] = $this->type($parameter);

        // The name is the required mechanism, empty when any is accepted.
        return new ParameterDescription(self::SOURCE, $this->via ?? '', $parameter->name(), new MixedType(), required: !$optional);
    }

    /**
     * @return array{class-string, bool}
     */
    private function type(HandlerParameter $parameter): array
    {
        $type = $parameter->reflection->getType();
        $class = $type instanceof ReflectionNamedType && !$type->isBuiltin() ? $type->getName() : null;
        if ($class === null || !(class_exists($class) || interface_exists($class))) {
            throw new InvalidApplication(sprintf('%s: #[Authenticated] needs a class or interface type.', $parameter->describe()));
        }

        return [$class, $type !== null && $type->allowsNull()];
    }
}
