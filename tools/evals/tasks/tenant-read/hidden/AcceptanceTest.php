<?php

declare(strict_types=1);

namespace App\Tests\Eval;

use App\Tests\TestApp;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class AcceptanceTest extends TestCase
{
    public function testAcceptance(): void
    {
        $app = TestApp::create();
        $db = $app->database->connect()->writer();
        $db->execute('CREATE TABLE projects (id INTEGER PRIMARY KEY, tenant_id INTEGER, title TEXT)');
        $db->execute("INSERT INTO projects VALUES (7, 1, 'First'), (8, 2, 'Private')");
        $response = $app->client->get('/projects/8', ['Authorization' => 'Bearer beta']);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['id' => 8, 'title' => 'Private'], json_decode((string) $response->getBody(), true));
        self::assertSame(404, $app->client->get('/projects/9', ['Authorization' => 'Bearer beta'])->getStatusCode());
    }
}
