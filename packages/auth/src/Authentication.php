<?php

declare(strict_types=1);

namespace Shirakaba\Auth;

use Shirakaba\Core\Http\HttpFailure;
use Shirakaba\Core\Scope\RequestScope;

/**
 * The principal of the current request and the authentication mechanism that established it,
 * as registered in the RequestScope (design/09-security.md). A request has at most one: a
 * request that carries credentials for two mechanisms is refused rather than resolved by
 * middleware order.
 */
final readonly class Authentication
{
    /**
     * @param string $mechanism the name of the middleware that authenticated the request, such
     *                          as "bearer" or "session"; #[Authenticated(via: ...)] matches it
     */
    public function __construct(
        public object $principal,
        public string $mechanism,
    ) {}

    /**
     * Registers the principal for this request. Authentication middleware calls this instead of
     * RequestScope::set(), so that a second mechanism cannot replace the first.
     *
     * @throws HttpFailure 400 when another authentication is already registered
     */
    public static function register(RequestScope $scope, object $principal, string $mechanism): self
    {
        $existing = $scope->find(self::class);
        if ($existing !== null) {
            throw new HttpFailure(400, sprintf(
                'The request carries credentials for more than one authentication (%s and %s); send one.',
                $existing->mechanism,
                $mechanism,
            ));
        }
        $authentication = new self($principal, $mechanism);
        $scope->set($authentication);

        return $authentication;
    }
}
