<?php

declare(strict_types=1);

namespace Shirakaba\Database;

/**
 * The Writer of a transaction, which only Writer::transaction() creates (design/08-database.md).
 * A function that takes a Transaction cannot be called outside one, so work that must be atomic
 * says so in its signature:
 *
 *     public static function once(Transaction $tx, string $key, Closure $work): mixed
 *
 * It is valid until its transaction ends; used after that, it throws instead of writing outside
 * the transaction.
 */
final class Transaction extends Writer
{
    private ?int $frame = null;

    /**
     * @internal called by Connection when the transaction begins
     */
    public function bind(int $frame): void
    {
        $this->frame = $frame;
    }

    public function withTimeout(float $seconds): static
    {
        $copy = parent::withTimeout($seconds);
        $copy->frame = $this->frame;

        return $copy;
    }

    protected function statements(): Connection
    {
        if ($this->frame === null || !$this->connection->isOpen($this->frame)) {
            throw new \LogicException('This Transaction was used after its transaction ended; use the Writer that started it, or start another transaction.');
        }

        return $this->connection;
    }
}
