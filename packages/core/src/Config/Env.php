<?php

declare(strict_types=1);

namespace Shirakaba\Core\Config;

use InvalidArgumentException;

/**
 * Typed access to environment variables, read once in the application's wiring
 * (design/09-security.md). A missing or malformed variable fails at start-up with its name, rather
 * than as an empty string deep in a request, and credentials come out as Secret:
 *
 *     $env = Env::fromProcess();
 *     $tokens = new Tokens($env->secret('NORTH_TOKEN'));
 *     $limit = $env->int('RATE_LIMIT', default: 60);
 *
 * Handlers and services receive the values, not Env, so configuration stays in the wiring.
 */
final readonly class Env
{
    /**
     * @param array<string, string> $variables
     */
    public function __construct(
        private array $variables,
    ) {}

    public static function fromProcess(): self
    {
        return new self(getenv());
    }

    /**
     * @throws InvalidArgumentException when the variable is missing or empty and has no default
     */
    public function string(string $name, ?string $default = null): string
    {
        $value = $this->variables[$name] ?? '';
        if ($value !== '') {
            return $value;
        }

        return $default ?? throw new InvalidArgumentException(sprintf('The environment variable %s is not set.', $name));
    }

    /**
     * @throws InvalidArgumentException when the variable is missing or empty
     */
    public function secret(string $name): Secret
    {
        return new Secret($this->string($name));
    }

    /**
     * @throws InvalidArgumentException when the variable is missing without a default, or not an integer
     */
    public function int(string $name, ?int $default = null): int
    {
        $value = $this->variables[$name] ?? '';
        if ($value === '' && $default !== null) {
            return $default;
        }
        if (preg_match('/^-?(0|[1-9][0-9]*)$/D', $value) !== 1) {
            throw new InvalidArgumentException(sprintf('The environment variable %s must be an integer.', $name));
        }

        return (int) $value;
    }

    /**
     * Accepts true, false, 1 and 0.
     *
     * @throws InvalidArgumentException when the variable is missing without a default, or not a boolean
     */
    public function bool(string $name, ?bool $default = null): bool
    {
        return match ($this->variables[$name] ?? '') {
            'true', '1' => true,
            'false', '0' => false,
            '' => $default ?? throw new InvalidArgumentException(sprintf('The environment variable %s is not set.', $name)),
            default => throw new InvalidArgumentException(sprintf('The environment variable %s must be true or false.', $name)),
        };
    }
}
