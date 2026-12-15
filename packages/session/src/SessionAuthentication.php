<?php

declare(strict_types=1);

namespace Shirakaba\Session;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Shirakaba\Auth\Authentication;
use Shirakaba\Core\Scope\RequestScope;

/** Resolve a fresh principal after SessionMiddleware. A missing or revoked account stays anonymous. */
final readonly class SessionAuthentication implements MiddlewareInterface
{
    /** @param \Closure(int|string, RequestScope): ?object $resolve */
    public function __construct(private \Closure $resolve, private string $key = 'user') {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $scope = RequestScope::from($request);
        $id = Session::in($scope)->value($this->key);
        if ((is_string($id) || is_int($id)) && $scope->find(Authentication::class) === null) {
            $principal = ($this->resolve)($id, $scope);
            if ($principal !== null) {
                $scope->set(new Authentication($principal));
            }
        }

        return $handler->handle($request);
    }
}
