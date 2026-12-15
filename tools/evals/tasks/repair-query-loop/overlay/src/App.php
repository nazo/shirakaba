<?php

declare(strict_types=1);

namespace App;

use Shirakaba\Core\AppBuilder;
use Shirakaba\Core\Http\Text;
use Shirakaba\Database\Database;
use Shirakaba\Database\Reader;
use Shirakaba\DatabaseBridge\DatabaseMiddleware;
use Shirakaba\DatabaseBridge\Db;
use Shirakaba\Json\Json;
use Shirakaba\Orm\Entities;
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
        $app
            ->get('/notes', static function (#[Db] Reader $db): Json {
                $notes = [];
                foreach (Entities::query(Note::class)->orderBy('createdAt', 'desc')->fetchAll($db) as $note) {
                    $author = Entities::get(User::class, $note->authorId, $db);
                    $notes[] = ['id' => $note->id, 'title' => $note->title, 'author' => $author->name];
                }

                return new Json($notes);
            })
            ->public()
            ->name('notes.list');

        return $app;
    }
}
