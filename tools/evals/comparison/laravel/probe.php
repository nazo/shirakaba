<?php

declare(strict_types=1);

// Runs the comparison cases through the Laravel HTTP kernel, one fresh application per
// request as under PHP-FPM. Usage: php probe.php <application directory> < cases.json

use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

$base = $argv[1];
require $base . '/autoload.php';
foreach (['bootstrap/cache', 'resources/views', 'storage/framework/cache', 'storage/framework/views', 'storage/logs'] as $directory) {
    if (!is_dir("$base/$directory")) {
        mkdir("$base/$directory", 0o777, true);
    }
}

$boot = static function () use ($base): Application {
    $app = require $base . '/bootstrap/app.php';
    $console = $app->make(ConsoleKernel::class);
    $console->bootstrap();
    $console->call('migrate', ['--force' => true]);
    DB::table('projects')->insert([
        ['id' => 7, 'tenant_id' => 1, 'title' => 'One'],
        ['id' => 8, 'tenant_id' => 2, 'title' => 'Two'],
    ]);
    DB::table('tasks')->insert([
        ['id' => 17, 'tenant_id' => 1, 'title' => 'Write'],
        ['id' => 18, 'tenant_id' => 2, 'title' => 'Review'],
    ]);
    return $app;
};

$app = require $base . '/bootstrap/app.php';
if ($app->make(ConsoleKernel::class)->call('optimize') !== 0) {
    throw new RuntimeException('optimize failed');
}
echo "built\n";

foreach (json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR) as [$method, $url, $token]) {
    $app = $boot();
    $kernel = $app->make(HttpKernel::class);
    $request = Request::create($url, $method, server: $token ? ['HTTP_AUTHORIZATION' => "Bearer $token"] : []);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    $status = $response->getStatusCode();
    $body = $status === 200 ? json_decode((string) $response->getContent(), true) : null;
    $mails = $app->make('mailer')->getSymfonyTransport();
    echo
        json_encode([
            $status,
            $body,
            DB::table('audit')->count(),
            $mails instanceof Illuminate\Mail\Transport\ArrayTransport ? $mails->messages()->count() : -1,
        ]),
        "\n";
    $app->flush();
}
