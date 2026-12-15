<?php

declare(strict_types=1);

namespace Teams;

use Shirakaba\Json\JsonDto;

#[JsonDto]
final readonly class Task
{
    public function __construct(public string $title) {}
}
