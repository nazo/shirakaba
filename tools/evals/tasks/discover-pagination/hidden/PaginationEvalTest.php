<?php

declare(strict_types=1);

namespace App\Tests\Eval;

use App\Tests\TestApp;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class PaginationEvalTest extends TestCase
{
    public function testListsUsersInPages(): void
    {
        $app = TestApp::create();
        $app
            ->database
            ->connect()
            ->writer()
            ->execute("INSERT INTO users (name, email) WITH RECURSIVE n(i) AS (SELECT 1 UNION ALL SELECT i + 1 FROM n WHERE i < 25) SELECT 'User ' || i, 'user' || i || '@example.com' FROM n");

        $first = $app->client->get('/users');
        self::assertSame(200, $first->getStatusCode());
        self::assertStringStartsWith('application/json', $first->getHeaderLine('Content-Type'));
        self::assertSame(self::users(1, 20), json_decode((string) $first->getBody(), true));
        self::assertSame(self::users(21, 25), json_decode((string) $app->client->get('/users?limit=5&after=20')->getBody(), true));
        self::assertSame(self::users(3, 4), json_decode((string) $app->client->get('/users?limit=2&after=2')->getBody(), true));
        self::assertSame([], json_decode((string) $app->client->get('/users?after=25')->getBody(), true));
        self::assertSame(self::users(1, 25), json_decode((string) $app->client->get('/users?limit=50')->getBody(), true));
    }

    public function testRejectsInvalidParameters(): void
    {
        $client = TestApp::create()->client;

        foreach (['/users?limit=0', '/users?limit=51', '/users?limit=-1', '/users?limit=ten', '/users?after=one', '/users?limit=2.5'] as $target) {
            $response = $client->get($target);
            self::assertSame(400, $response->getStatusCode(), $target);
            self::assertStringStartsWith('application/problem+json', $response->getHeaderLine('Content-Type'), $target);
        }
    }

    public function testOpenApiStatesTheLimitsAndTheBody(): void
    {
        exec(escapeshellarg(PHP_BINARY) . ' bin/app openapi', $lines, $status);
        self::assertSame(0, $status);
        $document = json_decode(implode("\n", $lines), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($document);
        $operation = self::at($document, 'paths', '/users', 'get');

        $parameters = [];
        foreach ((array) ($operation['parameters'] ?? []) as $parameter) {
            if (is_array($parameter) && ($parameter['in'] ?? null) === 'query' && is_string($parameter['name'] ?? null)) {
                $parameters[$parameter['name']] = self::resolve($document, $parameter['schema'] ?? null);
            }
        }
        self::assertSame('integer', $parameters['limit']['type'] ?? null);
        self::assertEquals(1, $parameters['limit']['minimum'] ?? null);
        self::assertEquals(50, $parameters['limit']['maximum'] ?? null);
        self::assertEquals(20, $parameters['limit']['default'] ?? null);
        self::assertSame('integer', $parameters['after']['type'] ?? null);

        $body = self::resolve($document, self::at($operation, 'responses', '200', 'content', 'application/json')['schema'] ?? null);
        self::assertSame('array', $body['type'] ?? null);
        $item = self::resolve($document, $body['items'] ?? null);
        self::assertSame('integer', self::resolve($document, self::at($item, 'properties')['id'] ?? null)['type'] ?? null);
        self::assertSame('string', self::resolve($document, self::at($item, 'properties')['name'] ?? null)['type'] ?? null);
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private static function users(int $from, int $to): array
    {
        return array_map(static fn (int $id): array => ['id' => $id, 'name' => "User $id"], range($from, $to));
    }

    /**
     * @param array<mixed> $value
     * @return array<mixed>
     */
    private static function at(array $value, string ...$keys): array
    {
        foreach ($keys as $key) {
            $next = $value[$key] ?? null;
            self::assertIsArray($next, $key);
            $value = $next;
        }

        return $value;
    }

    /**
     * @param array<mixed> $document
     * @return array<mixed>
     */
    private static function resolve(array $document, mixed $schema): array
    {
        self::assertIsArray($schema);
        $reference = $schema['$ref'] ?? null;
        if (is_string($reference)) {
            return self::at($document, ...array_slice(explode('/', $reference), 1));
        }

        return $schema;
    }
}
