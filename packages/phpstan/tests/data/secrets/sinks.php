<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Secrets;

use Psr\Log\LoggerInterface;
use Shirakaba\Core\Config\Secret;
use Shirakaba\Core\Http\Text;

function sinks(Secret $key, LoggerInterface $logger, string $name): void
{
    new Text('key ' . $key->reveal());
    $logger->warning(sprintf('Using %s for %s', $key->reveal(), $name));
    $error = new \RuntimeException($key->reveal());
    echo $key->reveal();
    new Text($name);
    $header = 'Bearer ' . $key->reveal();
    $later = new Text('ok', ...[static fn () => $key->reveal()]);
}
