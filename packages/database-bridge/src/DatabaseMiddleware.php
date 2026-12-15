<?php

declare(strict_types=1);

namespace Shirakaba\DatabaseBridge;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Shirakaba\Core\Scope\RequestScope;
use Shirakaba\Database\Database;

/**
 * Makes the databases available to #[Db] parameters: the default one, and others by name for
 * `#[Db('analytics')]`. No connection is opened until a handler asks for one.
 *
 *     $app->middleware(new DatabaseMiddleware($main, ['analytics' => $analytics]));
 */
final readonly class DatabaseMiddleware implements MiddlewareInterface
{
    private Databases $databases;

    /**
     * @param array<string, Database> $named
     */
    public function __construct(
        private Database $database,
        array $named = [],
    ) {
        $this->databases = new Databases($database, $named);
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $scope = RequestScope::from($request);
        $scope->set($this->database);
        $scope->set($this->databases);

        return $handler->handle($request);
    }
}
