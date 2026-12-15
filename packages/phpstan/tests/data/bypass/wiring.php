<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Bypass;

function wiring(): \PDO
{
    return new \PDO('sqlite:' . (getenv('DATABASE') ?: ':memory:'));
}
