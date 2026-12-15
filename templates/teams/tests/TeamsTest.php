<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Shirakaba\Core\Testing\TestClient;
use Shirakaba\Database\Database;
use Teams\App;
use Teams\Setup;
use Teams\Tokens;

final class TeamsTest extends TestCase
{
    public function testIsolationAndTaskCreation(): void
    {
        $pdo = PDO::connect('sqlite::memory:');
        $database = new Database(static fn (): PDO => $pdo);
        Setup::run($database);
        $client = new TestClient(App::builder($database, new Tokens('north', 'south'))->build());
        $north = ['Authorization' => 'Bearer north', 'Content-Type' => 'application/json'];
        $south = ['Authorization' => 'Bearer south', 'Content-Type' => 'application/json'];
        self::assertSame(200, $client->get('/health')->getStatusCode());
        self::assertSame(401, $client->get('/projects')->getStatusCode());
        self::assertSame(401, $client->get('/projects', ['Authorization' => 'Bearer invalid'])->getStatusCode());
        self::assertSame('[{"id":1,"name":"Docs","organisation":"North"}]', (string) $client->get('/projects', $north)->getBody());
        $url = '/projects/1/tasks';
        self::assertSame(404, $client->post($url, '{"title":"Foreign"}', $south)->getStatusCode());
        self::assertSame(400, $client->post($url, '{"title":" "}', $north)->getStatusCode());
        self::assertSame(201, $client->post($url, '{"title":"Ship"}', $north)->getStatusCode());
        self::assertSame(404, $client->get($url, $south)->getStatusCode());
        self::assertSame('[{"title":"Ship"}]', (string) $client->get($url, $north)->getBody());
        self::assertSame('[]', (string) $client->get('/projects/2/tasks', $south)->getBody());
    }

    public function testOnlyAdministratorsCancelTheirOrganisationsOrders(): void
    {
        $pdo = PDO::connect('sqlite::memory:');
        $database = new Database(static fn (): PDO => $pdo);
        Setup::run($database);
        $client = new TestClient(App::builder($database, new Tokens('north', 'south', 'north-admin'))->build());
        $north = ['Authorization' => 'Bearer north', 'Content-Type' => 'application/json'];
        $south = ['Authorization' => 'Bearer south', 'Content-Type' => 'application/json'];
        $admin = ['Authorization' => 'Bearer north-admin'];

        self::assertSame(201, $client->post('/orders', '{"title":"Paper"}', $north)->getStatusCode());
        self::assertSame(400, $client->post('/orders', '{"title":" "}', $north)->getStatusCode());
        self::assertSame('[{"id":1,"title":"Paper","status":"open"}]', (string) $client->get('/orders', $north)->getBody());
        self::assertSame('[]', (string) $client->get('/orders', $south)->getBody());
        self::assertSame(401, $client->post('/orders/1/cancel')->getStatusCode());
        self::assertSame(404, $client->post('/orders/1/cancel', '', $south)->getStatusCode());
        self::assertSame(403, $client->post('/orders/1/cancel', '', $north)->getStatusCode());
        self::assertSame(404, $client->post('/orders/2/cancel', '', $admin)->getStatusCode());
        self::assertSame('{"id":1,"title":"Paper","status":"cancelled"}', (string) $client->post('/orders/1/cancel', '', $admin)->getBody());
        self::assertSame('[{"id":1,"title":"Paper","status":"cancelled"}]', (string) $client->get('/orders', $north)->getBody());
    }
}
