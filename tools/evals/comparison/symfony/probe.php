<?php

declare(strict_types=1);

// Runs the comparison cases through the Symfony HTTP kernel, one fresh kernel per request
// as under PHP-FPM. Usage: php probe.php <application directory> < cases.json

use App\Kernel;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\Request;

$base = $argv[1];
require $base . '/autoload.php';

$kernel = new Kernel('dev', true);
$console = new Application($kernel);
$console->setAutoExit(false);
$output = new BufferedOutput();
if ($console->run(new ArrayInput(['command' => 'lint:container']), $output) !== 0) {
    throw new RuntimeException($output->fetch());
}
$kernel->shutdown();
echo "built\n";

foreach (json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR) as [$method, $url, $token]) {
    $kernel = new Kernel('dev', true);
    $kernel->boot();
    $connection = $kernel->getContainer()->get('doctrine')->getConnection();
    assert($connection instanceof Connection);
    $connection->executeStatement('CREATE TABLE projects (id INTEGER PRIMARY KEY, tenant_id INTEGER NOT NULL, title TEXT NOT NULL)');
    $connection->executeStatement('CREATE TABLE tasks (id INTEGER PRIMARY KEY, tenant_id INTEGER NOT NULL, title TEXT NOT NULL, done INTEGER NOT NULL DEFAULT 0, reminded INTEGER NOT NULL DEFAULT 0)');
    $connection->executeStatement("INSERT INTO tasks (id, tenant_id, title) VALUES (17, 1, 'Write'), (18, 2, 'Review')");
    $connection->executeStatement('CREATE TABLE audit (id INTEGER)');
    $connection->executeStatement("INSERT INTO projects VALUES (7, 1, 'One'), (8, 2, 'Two')");
    $mails = 0;
    $dispatcher = $kernel->getContainer()->get('event_dispatcher');
    assert($dispatcher instanceof Symfony\Component\EventDispatcher\EventDispatcherInterface);
    $dispatcher->addListener(Symfony\Component\Mailer\Event\SentMessageEvent::class, static function () use (&$mails): void {
        $mails++;
    });
    $request = Request::create($url, $method, server: $token ? ['HTTP_AUTHORIZATION' => "Bearer $token"] : []);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    $status = $response->getStatusCode();
    $body = $status === 200 ? json_decode((string) $response->getContent(), true) : null;
    echo json_encode([$status, $body, $connection->fetchOne('SELECT COUNT(*) FROM audit'), $mails]), "\n";
    $kernel->shutdown();
}
