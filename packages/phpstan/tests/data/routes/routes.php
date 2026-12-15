<?php

declare(strict_types=1);

use Shirakaba\Core\AppBuilder;
use Shirakaba\Core\Http\Text;
use Shirakaba\DatabaseBridge\Db;
use Shirakaba\Database\Writer;
use Shirakaba\PHPStan\Tests\Fixtures\Handlers;
use Shirakaba\PHPStan\Tests\Fixtures\Invokable;

$handlers = new Handlers();
$app = new AppBuilder();
$app->get('/ok', $handlers->show(...))->public();
$app->get('/closure', static fn (#[Db] Writer $db): Text => new Text('closure'))->public();
$app->get('/method', $handlers->touch(...))->public();
$app->head('/invokable', new Invokable())->public();
$app->post('/write', $handlers->touch(...))->public();
$app->get('/queries', static fn (#[Db] \Shirakaba\PHPStan\Tests\Fixtures\Queries $tasks): Text => new Text('queries'))->public();
$app->get('/commands', static fn (#[Db] \Shirakaba\PHPStan\Tests\Fixtures\Commands $tasks): Text => new Text('commands'))->public();
$app->group('/api/todos', static function (\Shirakaba\Core\RouteGroup $routes) use ($handlers): void {
    $routes->get('', $handlers->touch(...))->public();
    $routes->get('/{id}', $handlers->touch(...))->public();
});
