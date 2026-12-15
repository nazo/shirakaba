<?php

declare(strict_types=1);

namespace Shirakaba\Examples\Tasks;

use Shirakaba\Core\AppBuilder;
use Shirakaba\Core\RouteGroup;
use Shirakaba\Database\Database;
use Shirakaba\DatabaseBridge\DatabaseMiddleware;
use Shirakaba\OrmBridge\EntityFailures;

/**
 * Assembles the application in plain PHP (design/01-principles.md).
 */
final readonly class TaskApi
{
    public static function builder(Database $database): AppBuilder
    {
        $handlers = new TaskHandlers();

        $app = new AppBuilder();
        $app->middleware(new DatabaseMiddleware($database));
        $app->translateFailures(new EntityFailures());
        $app->group('/tasks', static function (RouteGroup $routes) use ($handlers): void {
            $routes
                ->get('', $handlers->list(...))
                ->public()
                ->name('tasks.list');
            $routes
                ->post('', $handlers->create(...))
                ->public()
                ->name('tasks.create');
            $routes
                ->post('/complete-all', $handlers->completeAll(...))
                ->public()
                ->name('tasks.completeAll');
            $routes
                ->get('/{id}', $handlers->show(...))
                ->public()
                ->name('tasks.show');
            $routes
                ->put('/{id}', $handlers->replace(...))
                ->public()
                ->name('tasks.replace');
            $routes
                ->patch('/{id}', $handlers->update(...))
                ->public()
                ->name('tasks.update');
            $routes
                ->post('/{id}/complete', $handlers->complete(...))
                ->public()
                ->name('tasks.complete');
            $routes
                ->delete('/{id}', $handlers->delete(...))
                ->public()
                ->name('tasks.delete');
            $routes
                ->post('/{id}/attachments', $handlers->attach(...))
                ->public()
                ->name('tasks.attach');
        });

        return $app;
    }
}
