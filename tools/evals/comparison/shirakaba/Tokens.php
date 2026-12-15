<?php

declare(strict_types=1);

namespace App;

use Shirakaba\Auth\TokenVerifier;
use Shirakaba\Core\Scope\RequestScope;

/** Test credentials: two members of tenants 1 and 2, and an administrator of tenant 1. */
final readonly class Tokens implements TokenVerifier
{
    public function verify(string $token, RequestScope $scope): ?Actor
    {
        return match ($token) {
            'alpha' => new Actor(1),
            'beta' => new Actor(2),
            'root' => new Actor(1, admin: true),
            default => null,
        };
    }
}
