<?php

declare(strict_types=1);

namespace Shirakaba\Session;

/** Explicit opt-out for applications that enforce CSRF protection elsewhere. */
final readonly class WithoutCsrf
{
    public function __construct(public string $reason)
    {
        if (trim($reason) === '') {
            throw new \InvalidArgumentException('Explain why CSRF protection is disabled.');
        }
    }
}
