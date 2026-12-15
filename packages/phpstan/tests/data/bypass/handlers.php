<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Bypass;

function handler(): void
{
    $token = getenv('TOKEN');
    $agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    header('X-Debug: 1');
    $curl = curl_init('https://example.com');
    $pdo = new \PDO('sqlite::memory:');
    $other = \PDO::connect('sqlite::memory:');
    $_SESSION['user'] = 1;
    exit(1);
}
