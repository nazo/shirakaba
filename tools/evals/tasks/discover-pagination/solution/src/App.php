<?php

declare(strict_types=1);

namespace App;

use Shirakaba\Core\AppBuilder;
use Shirakaba\Core\Extraction\Query;
use Shirakaba\Core\Http\Text;
use Shirakaba\Database\Database;
use Shirakaba\Database\Reader;
use Shirakaba\DatabaseBridge\DatabaseMiddleware;
use Shirakaba\DatabaseBridge\Db;
use Shirakaba\Json\Json;
use Shirakaba\Json\JsonResponse;
use Shirakaba\OrmBridge\EntityFailures;
use Shirakaba\Queue\Jobs;
use Shirakaba\Validation\Range;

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
        $app
            ->get(
                '/users',
                #[JsonResponse(200, UserSummary::class, list: true)]
                static function (#[Db] Reader $db, #[Query]
                    #[Range(min: 1, max: 50)] int $limit = 20, #[Query] int $after = 0): Json {
                    return new Json($db->fetchAll('SELECT id, name FROM users WHERE id > ? ORDER BY id LIMIT ?', [$after, $limit]));
                },
            )
            ->public()
            ->name('users.list');

        return $app;
    }
}
