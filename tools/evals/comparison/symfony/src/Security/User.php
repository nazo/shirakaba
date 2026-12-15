<?php

namespace App\Security;

use Symfony\Component\Security\Core\User\UserInterface;

final readonly class User implements UserInterface
{
    public function __construct(
        public int $tenantId,
        public bool $admin = false,
    ) {}

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function getUserIdentifier(): string
    {
        return (string) $this->tenantId;
    }
}
