<?php

declare(strict_types=1);

namespace Shirakaba\Database\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shirakaba\Database\Database;
use Shirakaba\Database\Transaction;
use Shirakaba\Database\Writer;

#[CoversClass(Transaction::class)]
#[CoversClass(Writer::class)]
final class TransactionTest extends TestCase
{
    private static function writer(): Writer
    {
        $db = new Database(static fn (): \PDO => new \PDO('sqlite::memory:'))->connect()->writer();
        $db->execute('CREATE TABLE notes (id INTEGER PRIMARY KEY, title TEXT NOT NULL)');

        return $db;
    }

    /**
     * Takes a Transaction, so it cannot be called with a plain Writer.
     */
    private static function insert(Transaction $tx, string $title): void
    {
        $tx->execute('INSERT INTO notes (title) VALUES (?)', [$title]);
    }

    public function testTheWorkReceivesATransaction(): void
    {
        $db = self::writer();

        $db->transaction(static function (Transaction $tx): void {
            self::insert($tx, 'outer');
            $tx->transaction(static fn (Transaction $inner) => self::insert($inner->withTimeout(5.0), 'inner'));
        });

        self::assertSame(2, $db->fetchValue('SELECT COUNT(*) FROM notes'));
    }

    public function testATransactionCannotBeUsedAfterItEnds(): void
    {
        $db = self::writer();
        $kept = $db->transaction(static fn (Transaction $tx): Transaction => $tx);
        $inner = $db->transaction(static fn (Transaction $tx): Transaction => $tx->transaction(
            static fn (Transaction $nested): Transaction => $nested->withTimeout(1.0),
        ));

        foreach ([$kept, $inner] as $transaction) {
            try {
                self::insert($transaction, 'late');
                self::fail('A Transaction must not write after its transaction ended.');
            } catch (\LogicException $e) {
                self::assertStringContainsString('after its transaction ended', $e->getMessage());
            }
        }

        // Not even inside a later transaction: it would write in a transaction it was not given.
        $this->expectException(\LogicException::class);
        $db->transaction(static fn (): array => $kept->fetchAll('SELECT 1'));
    }
}
