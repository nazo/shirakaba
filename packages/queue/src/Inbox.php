<?php

declare(strict_types=1);

namespace Shirakaba\Queue;

use Closure;
use Psr\Clock\ClockInterface;
use Shirakaba\Database\Error\UniqueViolation;
use Shirakaba\Database\Transaction;
use Shirakaba\Query\Insert;
use Shirakaba\Query\Select;
use Shirakaba\Query\Update;
use Shirakaba\Time\SystemClock;

/**
 * Runs work once per key (design/10-background-work.md). The key is recorded in the caller's
 * transaction together with the work's writes, so they commit or roll back together: a job
 * delivered twice, or a request sent again with the same idempotency key, finds the key and
 * gets the first result instead of doing the work again.
 *
 *     $db->transaction(static fn (Transaction $tx): array => Inbox::once($tx, 'payment:' . $key, static fn (): array => Payments::charge($tx, $request)));
 *
 * Two attempts at once are serialised by the key's unique index: the second waits for the first
 * transaction and then reads its result, or does the work if the first rolled back.
 */
final readonly class Inbox
{
    /**
     * @param non-empty-string $key at most 191 characters, such as "payment:" and the client's key
     * @param Closure(): (array<array-key, mixed>|scalar|null) $work
     * @return array<array-key, mixed>|scalar|null the work's result; on a repeat, the first result
     *                                             as JSON decodes it, so return arrays and scalars
     * @throws \JsonException when the result cannot be stored as JSON
     */
    public static function once(
        Transaction $tx,
        string $key,
        Closure $work,
        string $table = 'shirakaba_inbox',
        ClockInterface $clock = new SystemClock(),
    ): mixed {
        try {
            // A savepoint, so a duplicate key does not abort the caller's transaction (PostgreSQL).
            $tx->transaction(
                static fn (Transaction $inner): int => Insert::into($table)
                    ->values([
                        'idempotency_key' => $key,
                        'created_at' => $clock->now(),
                    ])
                    ->execute($inner),
            );
        } catch (UniqueViolation) {
            $stored = Select::from($table)->columns('result')->where('idempotency_key', '=', $key)->fetchOne($tx)['result'] ?? null;
            $result = is_string($stored) ? json_decode($stored, true, flags: JSON_THROW_ON_ERROR) : null;

            return is_array($result) || is_scalar($result) ? $result : null;
        }
        $result = $work();
        Update::table($table)
            ->set(['result' => json_encode($result, JSON_THROW_ON_ERROR)])
            ->where('idempotency_key', '=', $key)
            ->execute($tx);

        return $result;
    }
}
