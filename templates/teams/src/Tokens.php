<?php

declare(strict_types=1);

namespace Teams;

use Shirakaba\Auth\TokenVerifier;
use Shirakaba\Core\Config\Secret;
use Shirakaba\Core\Scope\RequestScope;

/**
 * Members of North and South, and an administrator of North. Tokens must be distinct and
 * nonempty; an empty one authenticates nobody.
 */
final readonly class Tokens implements TokenVerifier
{
    public function __construct(
        private Secret $north,
        private Secret $south,
        private Secret $northAdmin = new Secret(''),
    ) {}

    public function verify(string $token, RequestScope $scope): ?Member
    {
        $configured = array_filter([$this->north->reveal(), $this->south->reveal(), $this->northAdmin->reveal()]);
        if ($token === '' || count(array_unique($configured)) !== count($configured)) {
            return null;
        }

        return match (true) {
            $this->north->reveal() !== '' && $this->north->equals($token) => new Member(1),
            $this->south->reveal() !== '' && $this->south->equals($token) => new Member(2),
            $this->northAdmin->reveal() !== '' && $this->northAdmin->equals($token) => new Member(1, admin: true),
            default => null,
        };
    }
}
