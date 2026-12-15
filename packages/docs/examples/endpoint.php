<?php

declare(strict_types=1);

use Shirakaba\Core\AppBuilder;
use Shirakaba\Core\Extraction\Path;
use Shirakaba\Core\Http\Text;
use Shirakaba\Core\Testing\TestClient;

$app = new AppBuilder();
$app->get('/hello/{name}', static fn (#[Path] string $name): Text => new Text('Hello, ' . $name))->public();
$response = new TestClient($app->build())->get('/hello/Ada');
if ($response->getStatusCode() !== 200 || (string) $response->getBody() !== 'Hello, Ada') {
    throw new RuntimeException('Greeting failed.');
}
