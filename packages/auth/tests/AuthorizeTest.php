<?php

declare(strict_types=1);

namespace Shirakaba\Auth\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Shirakaba\Auth\Authentication;
use Shirakaba\Auth\Authorize;
use Shirakaba\Auth\Permit;
use Shirakaba\Auth\Tests\Fixtures\EditOrder;
use Shirakaba\Auth\Tests\Fixtures\Member;
use Shirakaba\Auth\Tests\Fixtures\Order;
use Shirakaba\Auth\Tests\Fixtures\Orders;
use Shirakaba\Auth\Tests\Fixtures\User;
use Shirakaba\Core\AppBuilder;
use Shirakaba\Core\Http\HttpFailure;
use Shirakaba\Core\Http\Text;
use Shirakaba\Core\InvalidApplication;
use Shirakaba\Core\Scope\RequestScope;
use Shirakaba\Core\Testing\TestClient;

#[CoversClass(Authorize::class)]
#[CoversClass(Permit::class)]
final class AuthorizeTest extends TestCase
{
    /**
     * Authenticates from an X-Member header ("tenant:admin") and provides the orders.
     */
    private static function app(): AppBuilder
    {
        $app = new AppBuilder();
        $app->middleware(new class implements MiddlewareInterface {
            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                $scope = RequestScope::from($request);
                $scope->set(new Orders([
                    '7' => new Order('7', 1, 'Paper'),
                    '8' => new Order('8', 2, 'Ink'),
                ]));
                $member = $request->getHeaderLine('X-Member');
                if ($member === 'robot') {
                    Authentication::register($scope, new User('robot'), 'test');
                } elseif ($member !== '') {
                    Authentication::register($scope, new Member((int) $member, str_ends_with($member, ':admin')), 'test');
                }

                return $handler->handle($request);
            }
        });
        $app->patch('/orders/{id}', static fn (#[Authorize(EditOrder::class)] Order $order): Text => new Text('edited ' . $order->title));
        $app->post('/orders/{id}/copy', self::copy(...));

        return $app;
    }

    /**
     * A method, so the permit's @param names its policy.
     *
     * @param Permit<Order, EditOrder> $permit
     */
    private static function copy(#[Authorize(EditOrder::class)] Permit $permit): Text
    {
        return new Text($permit->policy . ' ' . get_debug_type($permit->resource));
    }

    /**
     * @return array{int, string}
     */
    private static function patch(string $id, ?string $member): array
    {
        $response = new TestClient(self::app()->build())->patch('/orders/' . $id, '', $member === null ? [] : ['X-Member' => $member]);

        return [$response->getStatusCode(), $response->getStatusCode() === 200 ? (string) $response->getBody() : ''];
    }

    public function testLoadsTheResourceAndRunsThePolicy(): void
    {
        self::assertSame([200, 'edited Paper'], self::patch('7', '1:admin'));
        self::assertSame([403, ''], self::patch('7', '1:member'), 'The policy refuses members.');
        self::assertSame([404, ''], self::patch('8', '1:admin'), 'Another tenant\'s order is not found.');
        self::assertSame([404, ''], self::patch('9', '1:admin'));
        self::assertSame([401, ''], self::patch('7', null));
        self::assertSame([404, ''], self::patch('7', 'robot'), 'A principal the policy does not know.');
    }

    public function testHandsOutAPermit(): void
    {
        $response = new TestClient(self::app()->build())->post('/orders/7/copy', '', ['X-Member' => '1:admin']);

        self::assertSame(EditOrder::class . ' ' . Order::class, (string) $response->getBody());
    }

    public function testDeclaresAccessAndDescribesThePolicy(): void
    {
        $route = self::app()->describe()->routes[0] ?? null;

        self::assertNotNull($route);
        self::assertSame('authenticated', $route->access);
        self::assertSame(
            [Authorize::SOURCE, EditOrder::class],
            array_map(static fn ($parameter): array => [$parameter->source, $parameter->name], $route->parameters)[0] ?? null,
        );
    }

    public function testPermitCheckRunsThePolicy(): void
    {
        $order = new Order('7', 1, 'Paper');

        self::assertSame($order, Permit::check(new EditOrder(), new Member(1, true), $order)->resource);
        $this->expectException(HttpFailure::class);
        Permit::check(new EditOrder(), new Member(1, false), $order);
    }

    public function testRejectsAKeyTheRouteDoesNotHave(): void
    {
        $app = new AppBuilder();
        $app->patch('/orders/{order}', static fn (#[Authorize(EditOrder::class)] Order $order): Text => new Text('x'));

        $this->expectException(InvalidApplication::class);
        $this->expectExceptionMessage('route parameter {id}');
        $app->build();
    }

    public function testRejectsANullableParameter(): void
    {
        $app = new AppBuilder();
        $app->patch('/orders/{id}', static fn (#[Authorize(EditOrder::class)] ?Order $order): Text => new Text('x'))->public();

        $this->expectException(InvalidApplication::class);
        $app->build();
    }
}
