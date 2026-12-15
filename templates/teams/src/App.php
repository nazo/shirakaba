<?php

declare(strict_types=1);

namespace Teams;

use PDO;
use Shirakaba\Auth\Authenticated;
use Shirakaba\Auth\Authorize;
use Shirakaba\Auth\BearerAuthentication;
use Shirakaba\Auth\Permit;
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
use Shirakaba\Orm\Entities;

final class App
{
    public static function database(): Database
    {
        return new Database(static fn (): PDO => PDO::connect('sqlite:' . dirname(__DIR__) . '/teams.sqlite'));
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
        $app->get('/orders', #[JsonResponse(200, OrderView::class, list: true)]
        static function (#[Authenticated] Member $member, #[Db] Reader $db): Json {
            $orders = Entities::query(Order::class)->scoped(new InOrganisation($member->organisation))->orderBy('id')->projectAll(OrderView::class, $db);
            return new Json($orders);
        })->name('orders');
        $app->post('/orders', #[JsonResponse(201, OrderView::class)]
        static function (#[Authenticated] Member $member, #[JsonBody] NewOrder $input, #[Db] Writer $db): Json {
            if (trim($input->title) === '') {
                throw new HttpFailure(400);
            }
            $order = Entities::insert(new Order($member->organisation, $input->title), $db, scopes: [new InOrganisation($member->organisation)]);
            return new Json(Entities::project($order, OrderView::class), 201);
        })->name('orders.create');
        // A method, so the permit's @param names its policy (a closure's cannot).
        $app->post('/orders/{id}/cancel', self::cancelOrder(...))->name('orders.cancel');
        return $app;
    }

    /**
     * @param Permit<Order, CancelOrder> $permit
     */
    #[JsonResponse(200, OrderView::class)]
    private static function cancelOrder(#[Authorize(CancelOrder::class)] Permit $permit, #[Db] Writer $db): Json
    {
        return new Json(Entities::project(Orders::cancel($permit, $db), OrderView::class));
    }

    private static function requireProject(Member $member, int $id, Reader $db): void
    {
        if ($db->fetchOne('SELECT id FROM projects WHERE id = ? AND organisation = ?', [$id, $member->organisation]) === null) {
            throw new HttpFailure(404);
        }
    }
}
