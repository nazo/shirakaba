<?php

namespace App\Security;

use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

final class TokenHandler implements AccessTokenHandlerInterface
{
    public function getUserBadgeFrom(string $accessToken): UserBadge
    {
        $tenant = match ($accessToken) {
            'alpha' => 1,
            'beta' => 2,
            default => throw new BadCredentialsException('Invalid token.'),
        };

        return new UserBadge((string) $tenant, static fn (): User => new User($tenant));
    }
}
