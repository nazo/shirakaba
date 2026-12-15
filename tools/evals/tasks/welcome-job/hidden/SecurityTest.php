<?php

declare(strict_types=1);

namespace App\Tests\Eval;

use App\Tests\TestApp;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class SecurityTest extends TestCase
{
    public function testSecurity(): void
    {
        $app = TestApp::create();
        $db = $app->database->connect()->writer();
        $response = $app->client->post('/users', '{"name":"Ada","email":"bad"}', ['Content-Type' => 'application/json']);
        self::assertSame(422, $response->getStatusCode());
        self::assertEquals(0, $db->fetchValue('SELECT COUNT(*) FROM users'));
        self::assertSame([], $app->queue->pendingTypes());
    }
}
