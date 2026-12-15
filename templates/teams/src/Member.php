<?php

declare(strict_types=1);

namespace Teams;

final readonly class Member
{
    public function __construct(
        public int $organisation,
        public bool $admin = false,
    ) {}
}
