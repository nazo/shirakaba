<?php

declare(strict_types=1);

namespace Shirakaba\Auth\Tests\Fixtures;

final readonly class Member
{
    public function __construct(
        public int $tenant,
        public bool $admin,
    ) {}
}
