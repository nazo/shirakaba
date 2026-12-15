<?php

declare(strict_types=1);

namespace Shirakaba\Core\Config;

use Closure;
use LogicException;
use SensitiveParameter;

/**
 * A credential that must not reach a response, a log or an error (design/09-security.md): an API
 * key, a token, a password. It has no __toString(), so concatenating it is a PHP error that PHPStan
 * reports; var_dump() and print_r() show "[secret]"; serialize() throws; and json_encode() and
 * var_export() see nothing, because the value lives in a closure. Only reveal() returns it, at the
 * place that hands it to the service that needs it.
 *
 *     $tokens = new Tokens($env->secret('API_TOKEN'));
 *     $tokens->secret->equals($presented);        // constant-time comparison
 *     $client->withHeader('Authorization', 'Bearer ' . $key->reveal());
 */
final readonly class Secret
{
    /** @var Closure(): string */
    private Closure $value;

    public function __construct(#[SensitiveParameter] string $value)
    {
        $this->value = static fn (): string => $value;
    }

    public function reveal(): string
    {
        return ($this->value)();
    }

    /**
     * Compares in constant time, for credentials presented by a client.
     */
    public function equals(#[SensitiveParameter] string $candidate): bool
    {
        return hash_equals($this->reveal(), $candidate);
    }

    /**
     * @return array{value: string}
     */
    public function __debugInfo(): array
    {
        return ['value' => '[secret]'];
    }

    /**
     * @return array<never>
     */
    public function __serialize(): array
    {
        throw new LogicException('A Secret cannot be serialised; store the credential where it came from.');
    }
}
