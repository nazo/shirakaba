<?php

declare(strict_types=1);

namespace Teams;

use Shirakaba\Auth\TokenVerifier;
use Shirakaba\Core\Scope\RequestScope;

/**
 * Members of North and South, and an administrator of North. Tokens must be distinct and
 * nonempty; an empty one authenticates nobody.
 */
final readonly class Tokens implements TokenVerifier
{
    public function __construct(
        private string $north,
        private string $south,
        private string $northAdmin = '',
    ) {}

    public function verify(string $token, RequestScope $scope): ?Member
    {
        $tokens = [$this->north, $this->south, $this->northAdmin];
        if ($token === '' || count(array_unique(array_filter($tokens))) !== count(array_filter($tokens))) {
            return null;
        }

        return match (true) {
            $this->north !== '' && hash_equals($this->north, $token) => new Member(1),
            $this->south !== '' && hash_equals($this->south, $token) => new Member(2),
            $this->northAdmin !== '' && hash_equals($this->northAdmin, $token) => new Member(1, admin: true),
            default => null,
        };
    }
}
