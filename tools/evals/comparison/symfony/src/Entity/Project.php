<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'projects')]
class Project
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column] public readonly int $id,
        #[ORM\Column] public readonly int $tenantId,
        #[ORM\Column] public readonly string $title,
    ) {}
}
