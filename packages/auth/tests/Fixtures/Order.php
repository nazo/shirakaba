<?php

declare(strict_types=1);

namespace Shirakaba\Auth\Tests\Fixtures;

final readonly class Order
{
    public function __construct(
        public string $id,
        public int $tenant,
        public string $title,
    ) {}
}
