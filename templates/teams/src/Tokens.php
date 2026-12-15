<?php

declare(strict_types=1);

namespace Teams;

use Shirakaba\Auth\TokenVerifier;
use Shirakaba\Core\Scope\RequestScope;

final readonly class Tokens implements TokenVerifier
{
    public function __construct(private string $first, private string $second) {}

    public function verify(string $token, RequestScope $scope): ?Member
    {
        if ($this->first === $this->second || $token === '') {
            return null;
        }
        return match (true) {
            hash_equals($this->first, $token) => new Member(1),
            hash_equals($this->second, $token) => new Member(2),
            default => null,
        };
    }
}
