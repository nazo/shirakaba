<?php

declare(strict_types=1);

namespace App;

use Shirakaba\Auth\TokenVerifier;
use Shirakaba\Core\Scope\RequestScope;

/** Test credentials for the two accounts. */
final readonly class Tokens implements TokenVerifier
{
    public function verify(string $token, RequestScope $scope): ?Actor
    {
        return match ($token) {
            'alpha' => new Actor(1),
            'beta' => new Actor(2),
            default => null,
        };
    }
}
