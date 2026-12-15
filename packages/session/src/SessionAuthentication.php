<?php

declare(strict_types=1);

namespace Shirakaba\Session;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Shirakaba\Auth\Authentication;
use Shirakaba\Core\Scope\RequestScope;

/**
 * Resolve a fresh principal after SessionMiddleware. A missing or revoked account stays anonymous.
 * The authentication is registered as $name, "session" by default; a request that also carries
 * another credential, such as a bearer token, is refused (design/09-security.md).
 */
final readonly class SessionAuthentication implements MiddlewareInterface
{
    /** @param \Closure(int|string, RequestScope): ?object $resolve */
    public function __construct(
        private \Closure $resolve,
        private string $key = 'user',
        private string $name = 'session',
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $scope = RequestScope::from($request);
        $id = Session::in($scope)->value($this->key);
        if (is_string($id) || is_int($id)) {
            $principal = ($this->resolve)($id, $scope);
            if ($principal !== null) {
                Authentication::register($scope, $principal, $this->name);
            }
        }

        return $handler->handle($request);
    }
}
