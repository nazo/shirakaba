<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Shirakaba\Core\Testing\TestClient;
use Shirakaba\Database\Database;
use Teams\App;
use Teams\Tokens;

final class TeamsTest extends TestCase
{
    public function testIsolationAndTaskCreation(): void
    {
        $pdo = PDO::connect('sqlite::memory:');
        $database = new Database(static fn (): PDO => $pdo);
        App::setup($database);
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
}
