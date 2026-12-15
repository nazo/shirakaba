<?php

declare(strict_types=1);

namespace Shirakaba\Queue\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shirakaba\Database\Database;
use Shirakaba\Database\Testing\TestDatabases;
use Shirakaba\Database\Transaction;
use Shirakaba\Database\Writer;
use Shirakaba\Migrations\Migrator;
use Shirakaba\Queue\CreateInboxTable;
use Shirakaba\Queue\Inbox;

#[CoversClass(Inbox::class)]
#[CoversClass(CreateInboxTable::class)]
final class InboxTest extends TestCase
{
    /**
     * @return array<string, array{Database}>
     */
    public static function databases(): array
    {
        return TestDatabases::available() + ['sqlite' => [new Database(static fn (): \PDO => new \PDO('sqlite::memory:'))]];
    }

    private static function writer(Database $database): Writer
    {
        $connection = $database->connect();
        $db = $connection->writer();
        $db->execute('DROP TABLE IF EXISTS charges');
        $db->execute('DROP TABLE IF EXISTS shirakaba_inbox');
        $db->execute('DROP TABLE IF EXISTS shirakaba_migrations');
        new Migrator($connection, ['inbox' => new CreateInboxTable()])->migrate();
        $db->execute('CREATE TABLE charges (amount INTEGER NOT NULL)');

        return $db;
    }

    /**
     * @return array<array-key, mixed>|scalar|null
     */
    private static function charge(Writer $db, string $key, int $amount, bool $fail = false): array|string|int|float|bool|null
    {
        return $db->transaction(static function (Transaction $tx) use ($key, $amount, $fail): array|string|int|float|bool|null {
            $result = Inbox::once($tx, 'payment:' . $key, static function () use ($tx, $amount): array {
                $tx->execute('INSERT INTO charges (amount) VALUES (?)', [$amount]);

                return ['charged' => $amount, 'receipt' => 'r-' . $amount];
            });
            if ($fail) {
                throw new \RuntimeException('The rest of the request failed.');
            }

            return $result;
        });
    }

    #[DataProvider('databases')]
    public function testARepeatGetsTheFirstResultWithoutTheWork(Database $database): void
    {
        $db = self::writer($database);

        self::assertSame(['charged' => 500, 'receipt' => 'r-500'], self::charge($db, 'a', 500));
        self::assertSame(['charged' => 500, 'receipt' => 'r-500'], self::charge($db, 'a', 900), 'The repeat returns the first result.');
        self::assertSame(['charged' => 700, 'receipt' => 'r-700'], self::charge($db, 'b', 700));
        self::assertEquals(2, $db->fetchValue('SELECT COUNT(*) FROM charges'));
    }

    #[DataProvider('databases')]
    public function testARolledBackAttemptLeavesTheKeyFree(Database $database): void
    {
        $db = self::writer($database);

        try {
            self::charge($db, 'a', 500, fail: true);
            self::fail('The transaction must roll back.');
        } catch (\RuntimeException) {
        }
        self::assertEquals(0, $db->fetchValue('SELECT COUNT(*) FROM charges'));
        self::assertSame(['charged' => 500, 'receipt' => 'r-500'], self::charge($db, 'a', 500));
        self::assertEquals(1, $db->fetchValue('SELECT COUNT(*) FROM charges'));
    }
}
