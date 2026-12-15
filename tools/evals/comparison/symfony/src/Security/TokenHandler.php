<?php

namespace App\Security;

use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

final class TokenHandler implements AccessTokenHandlerInterface
{
    public function getUserBadgeFrom(string $accessToken): UserBadge
    {
        [$tenant, $admin] = match ($accessToken) {
            'alpha' => [1, false],
            'beta' => [2, false],
            'root' => [1, true],
            default => throw new BadCredentialsException('Invalid token.'),
        };

        return new UserBadge($accessToken, static fn (): User => new User($tenant, $admin));
    }
}
