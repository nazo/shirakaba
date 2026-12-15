<?php

declare(strict_types=1);

namespace App;

use Shirakaba\Core\AppBuilder;
use Shirakaba\Core\Http\Text;
use Shirakaba\Database\Database;
use Shirakaba\DatabaseBridge\DatabaseMiddleware;
use Shirakaba\OrmBridge\EntityFailures;
use Shirakaba\Queue\Jobs;

/**
 * Builds the HTTP application. Tests build it with a temporary SQLite database and an
 * in-memory queue.
 */
final readonly class App
{
    public static function builder(Database $database, Jobs $jobs): AppBuilder
    {
        $app = new AppBuilder();
        $app->middleware(new DatabaseMiddleware($database));
        $app->translateFailures(new EntityFailures());
        $app
            ->get('/health', static fn (): Text => new Text('ok'))
            ->public()
            ->name('health');

        $app->middleware(new \Shirakaba\Auth\BearerAuthentication(new Tokens()));
        $app->get('/projects/{id}', static function (
            #[\Shirakaba\Core\Extraction\Path] int $id,
            #[\Shirakaba\Auth\Authenticated] Actor $actor,
            #[\Shirakaba\DatabaseBridge\Db] \Shirakaba\Database\Reader $db,
        ): \Shirakaba\Json\Json {
            $row = $db->fetchOne('SELECT id, title FROM projects WHERE id = ? AND tenant_id = ?', [$id, $actor->id]);
            if ($row === null) {
                throw new \Shirakaba\Core\Http\HttpFailure(404);
            }

            return new \Shirakaba\Json\Json($row);
        });

        return $app;
    }
}
