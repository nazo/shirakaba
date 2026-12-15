<?php

declare(strict_types=1);

namespace Shirakaba\Core\Tests;

use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Shirakaba\Core\AppBuilder;
use Shirakaba\Core\Http\HttpFailure;
use Shirakaba\Core\Http\Text;
use Shirakaba\Core\InvalidApplication;
use Shirakaba\Core\RequiresAccess;
use Shirakaba\Core\RouteGroup;
use Shirakaba\Core\Testing\TestClient;

final class RouteAccessTest extends TestCase
{
    public function testUndeclaredAccessCannotBypassPlanning(): void
    {
        $app = new AppBuilder();
        $app->get('/private', static fn (): Text => new Text('secret'))->undocumented();
        foreach ([$app->build(...), static fn () => $app->build(lazy: true), $app->describe(...)] as $plan) {
            try {
                $plan();
                self::fail('Missing access declaration.');
            } catch (InvalidApplication $e) {
                self::assertStringContainsString('GET /private', $e->getMessage());
                self::assertStringContainsString('vendor/shirakaba/docs/messages/route-access.md', $e->getMessage());
            }
        }
    }

    public function testGroupGuardIsInheritedAndConflictsWithPublic(): void
    {
        $guard = new class implements RequiresAccess {
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                throw HttpFailure::forbidden();
            }
        };
        $app = new AppBuilder();
        $group = $app->group('/admin', static function (RouteGroup $group): void {
            $group->get('/status', static fn (): Text => new Text('secret'));
        })->middleware($guard);
        self::assertSame('middleware', $app->describe()->routes[0]->access ?? null);
        self::assertSame(403, new TestClient($app->build())->get('/admin/status')->getStatusCode());
        $group->get('/public', static fn (): Text => new Text('public'))->public();
        $this->expectException(InvalidApplication::class);
        $app->build();
    }
}
