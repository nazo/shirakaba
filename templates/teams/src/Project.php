<?php

declare(strict_types=1);

namespace Teams;

use Shirakaba\Json\JsonDto;

#[JsonDto]
final readonly class Project
{
    public function __construct(public int $id, public string $name, public string $organisation) {}
}
