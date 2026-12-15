<?php

declare(strict_types=1);

namespace App;

final readonly class Actor
{
    public function __construct(
        public int $id,
        public bool $admin = false,
    ) {}
}
