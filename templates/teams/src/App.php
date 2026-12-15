<?php

declare(strict_types=1);

namespace Teams;

use PDO;
use Shirakaba\Auth\Authenticated;
use Shirakaba\Auth\BearerAuthentication;
use Shirakaba\Core\AppBuilder;
use Shirakaba\Core\Extraction\Path;
use Shirakaba\Core\Http\HttpFailure;
use Shirakaba\Core\Http\Text;
use Shirakaba\Database\Database;
use Shirakaba\Database\Reader;
use Shirakaba\Database\Writer;
use Shirakaba\DatabaseBridge\DatabaseMiddleware;
use Shirakaba\DatabaseBridge\Db;
use Shirakaba\Json\Json;
use Shirakaba\Json\JsonBody;
use Shirakaba\Json\JsonResponse;

final class App
{
    public static function database(): Database
    {
        return new Database(static fn (): PDO => PDO::connect('sqlite:' . dirname(__DIR__) . '/teams.sqlite'));
    }

    public static function setup(Database $database): void
    {
        $db = $database->connect()->writer();
        $db->transaction(static function (Writer $db): void {
            $db->execute('CREATE TABLE IF NOT EXISTS organisations (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
            $db->execute('CREATE TABLE IF NOT EXISTS projects (id INTEGER PRIMARY KEY, organisation INTEGER NOT NULL REFERENCES organisations(id), name TEXT NOT NULL)');
            $db->execute('CREATE TABLE IF NOT EXISTS tasks (id INTEGER PRIMARY KEY, project INTEGER NOT NULL REFERENCES projects(id), title TEXT NOT NULL)');
            $db->execute("INSERT OR IGNORE INTO organisations VALUES (1, 'North'), (2, 'South')");
            $db->execute("INSERT OR IGNORE INTO projects VALUES (1, 1, 'Docs'), (2, 2, 'Design')");
        });
    }

    public static function builder(Database $database, Tokens $tokens): AppBuilder
    {
        $app = new AppBuilder();
        $app->middleware(new DatabaseMiddleware($database), new BearerAuthentication($tokens));
        $app
            ->get('/health', static fn (): Text => new Text('ok'))
            ->public()
            ->name('health');
        $app->get('/projects', #[JsonResponse(200, Project::class, list: true)]
        static function (#[Authenticated] Member $member, #[Db] Reader $db): Json {
            return new Json($db->fetchAll('SELECT p.id, p.name, o.name AS organisation FROM projects p JOIN organisations o ON o.id = p.organisation WHERE o.id = ? ORDER BY p.id', [
                $member->organisation,
            ]));
        })->name('projects');
        $app->get('/projects/{id}/tasks', #[JsonResponse(200, Task::class, list: true)]
        static function (#[Authenticated] Member $member, #[Path] int $id, #[Db] Reader $db): Json {
            self::requireProject($member, $id, $db);
            return new Json($db->fetchAll('SELECT title FROM tasks WHERE project = ? ORDER BY id', [$id]));
        })->name('tasks');
        $app->post('/projects/{id}/tasks', #[JsonResponse(201, Task::class)]
        static function (#[Authenticated] Member $member, #[Path] int $id, #[JsonBody] Task $task, #[Db] Writer $db): Json {
            if (trim($task->title) === '') {
                throw new HttpFailure(400);
            }
            $count = $db->execute('INSERT INTO tasks(project, title) SELECT id, ? FROM projects WHERE id = ? AND organisation = ?', [
                $task->title,
                $id,
                $member->organisation,
            ]);
            if ($count === 0) {
                throw new HttpFailure(404);
            }
            return new Json($task, 201);
        })->name('tasks.create');
        return $app;
    }

    private static function requireProject(Member $member, int $id, Reader $db): void
    {
        if ($db->fetchOne('SELECT id FROM projects WHERE id = ? AND organisation = ?', [$id, $member->organisation]) === null) {
            throw new HttpFailure(404);
        }
    }
}
