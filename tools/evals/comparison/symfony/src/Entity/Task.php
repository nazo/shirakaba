<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'tasks')]
class Task
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column] public readonly int $id,
        #[ORM\Column] public readonly int $tenantId,
        #[ORM\Column] public readonly string $title,
        #[ORM\Column] public bool $done = false,
        #[ORM\Column] public bool $reminded = false,
    ) {}
}
