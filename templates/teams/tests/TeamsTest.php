<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Shirakaba\Core\Config\Secret;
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
        $client = new TestClient(App::builder($database, new Tokens(new Secret('north'), new Secret('south')))->build());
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
        $client = new TestClient(App::builder($database, new Tokens(new Secret('north'), new Secret('south'), new Secret('north-admin')))->build());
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

    public function testAPaymentIsChargedOnceAndARefusedOneLeavesNothing(): void
    {
        $pdo = PDO::connect('sqlite::memory:');
        $database = new Database(static fn (): PDO => $pdo);
        Setup::run($database);
        $client = new TestClient(App::builder($database, new Tokens(new Secret('north'), new Secret('south')))->build());
        $north = ['Authorization' => 'Bearer north', 'Content-Type' => 'application/json'];
        $count = static function (string $table) use ($pdo): mixed {
            $statement = $pdo->query('SELECT COUNT(*) FROM ' . $table);
            self::assertNotFalse($statement);

            return $statement->fetchColumn();
        };
        $client->post('/orders', '{"title":"Paper"}', $north);
        $client->post('/orders', '{"title":"Ink"}', $north);

        $first = $client->post('/orders/1/pay', '{"amount":1200}', $north + ['Idempotency-Key' => 'k1']);
        $again = $client->post('/orders/1/pay', '{"amount":1200}', $north + ['Idempotency-Key' => 'k1']);
        self::assertSame(200, $first->getStatusCode());
        self::assertSame('{"order":1,"amount":1200,"status":"paid"}', (string) $first->getBody());
        self::assertSame((string) $first->getBody(), (string) $again->getBody(), 'A repeat gets the first answer.');
        self::assertSame(1, $count('payments'), 'A repeat charges nothing.');
        self::assertSame(1, $count('shirakaba_jobs'), 'A repeat queues no second confirmation.');
        self::assertSame(409, $client->post('/orders/1/pay', '{"amount":1200}', $north + ['Idempotency-Key' => 'k2'])->getStatusCode());

        $refused = $client->post('/orders/2/pay', '{"amount":200000}', $north + ['Idempotency-Key' => 'k3']);
        self::assertSame(422, $refused->getStatusCode());
        self::assertSame(1, $count('payments'), 'The refused payment rolled back.');
        self::assertSame(1, $count('shirakaba_jobs'), 'Its confirmation was rolled back with it.');
        self::assertSame(1, $count('shirakaba_inbox'), 'Its key is free for a corrected request.');
        self::assertSame(400, $client->post('/orders/2/pay', '{"amount":100}', $north)->getStatusCode());
        self::assertSame(404, $client->post('/orders/2/pay', '{"amount":100}', ['Authorization' => 'Bearer south', 'Content-Type' => 'application/json', 'Idempotency-Key' => 'k4'])->getStatusCode());
    }
}
