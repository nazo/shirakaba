<?php

declare(strict_types=1);

namespace Shirakaba\Conformance\Tests;

use Fiber;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shirakaba\Database\Database;
use Shirakaba\Database\Testing\TestDatabases;
use Shirakaba\Database\Transaction;
use Shirakaba\Database\Writer;

/**
 * Replays traces of packages/database/specifications/transactions.qnt against a connection on
 * SQLite, MySQL and PostgreSQL (docs/research/evals/phase-3-quint.md). transaction() takes a
 * closure, so each level runs in a Fiber that waits for the model's next step: begin nests another
 * transaction(), commit returns from the closure and rollback throws. After every step the rows
 * another connection sees must be the model's committed rows, and the callbacks that ran its run
 * callbacks.
 */
#[CoversNothing]
final class TransactionModelTest extends TestCase
{
    private const string TRACES = __DIR__ . '/traces/transactions';

    /** @var list<int> */
    private array $ran = [];

    /** @var array<int, Transaction> by the model's frame */
    private array $frames = [];

    private ?bool $staleRefused = null;

    /**
     * @return iterable<string, array{Database, string}>
     */
    public static function traces(): iterable
    {
        $file = tempnam(sys_get_temp_dir(), 'shirakaba-transactions-');
        self::assertIsString($file);
        $databases = ['sqlite' => [new Database(static fn (): PDO => PDO::connect('sqlite:' . $file))]] + TestDatabases::available();
        $traces = glob(self::TRACES . '/*.itf.json');
        self::assertIsArray($traces);
        foreach ($databases as $name => [$database]) {
            foreach ($traces as $trace) {
                yield $name . ' ' . basename($trace, '.itf.json') => [$database, $trace];
            }
        }
    }

    #[DataProvider('traces')]
    public function testFollowsTheModel(Database $database, string $file): void
    {
        $setup = $database->connect()->writer();
        $setup->execute('DROP TABLE IF EXISTS model_rows');
        $setup->execute('CREATE TABLE model_rows (value INTEGER NOT NULL)');
        $observer = $database->connect()->reader();
        $writer = $database->connect()->writer();
        $fiber = new Fiber(fn () => $this->level($writer, null));
        $fiber->start();
        $open = 0;
        try {
            $this->replay($fiber, $observer, Itf::states($file), basename($file), $open);
        } finally {
            // A trace may end inside transactions; roll them back so the next test's setup is not blocked.
            for (; $open > 0; $open--) {
                $fiber->resume(['rollback', 0]);
            }
        }
    }

    /**
     * @param Fiber<mixed, array{string, int}, null, mixed> $fiber
     * @param array<mixed> $states
     */
    private function replay(Fiber $fiber, \Shirakaba\Database\Reader $observer, array $states, string $file, int &$open): void
    {
        foreach (array_slice($states, 1, preserve_keys: true) as $index => $state) {
            self::assertIsArray($state);
            $outcome = is_array($state['outcome'] ?? null) ? $state['outcome'] : [];
            $kind = is_string($outcome['kind'] ?? null) ? $outcome['kind'] : '';
            $where = sprintf('%s, step %s (%s)', $file, (string) $index, $kind);
            $this->staleRefused = null;
            $fiber->resume([$kind, Itf::int($outcome['value'] ?? null)]);
            if ($kind === 'stale') {
                self::assertTrue($this->staleRefused, $where . ': a Transaction whose level ended must be refused');
            }
            $rows = array_map(
                static fn (mixed $value): int => is_numeric($value) ? (int) $value : 0,
                array_column($observer->fetchAll('SELECT value FROM model_rows'), 'value'),
            );
            sort($rows);
            $committed = Itf::ints($state['committed'] ?? null);
            sort($committed);
            self::assertSame($committed, $rows, $where . ': the rows another connection sees');
            self::assertSame(Itf::ints($state['ran'] ?? null), $this->ran, $where . ': the callbacks that ran');
            $open = is_array($state['levels'] ?? null) ? count($state['levels']) : 0;
        }
    }

    /**
     * Runs the model's steps at one level until it commits (returns) or rolls back (throws).
     */
    private function level(Writer $db, ?Transaction $transaction): null
    {
        while (true) {
            $step = Fiber::suspend();
            $kind = is_array($step) && is_string($step[0] ?? null) ? $step[0] : '';
            $value = is_array($step) && is_int($step[1] ?? null) ? $step[1] : 0;
            if ($kind === 'begin') {
                try {
                    $db->transaction(function (Transaction $inner) use ($value): null {
                        $this->frames[$value] = $inner;

                        return $this->level($inner, $inner);
                    });
                } catch (RuntimeException) {
                    // The inner level rolled back; this level goes on.
                }
            } elseif ($kind === 'write') {
                $db->execute('INSERT INTO model_rows (value) VALUES (?)', [$value]);
            } elseif ($kind === 'afterCommit') {
                $db->afterCommit(function () use ($value): void {
                    $this->ran[] = $value;
                });
            } elseif ($kind === 'commit' && $transaction !== null) {
                return null;
            } elseif ($kind === 'rollback' && $transaction !== null) {
                throw new RuntimeException('Rolled back by the model.');
            } elseif ($kind === 'stale') {
                try {
                    ($this->frames[$value] ?? self::fail('An unknown frame.'))->execute('INSERT INTO model_rows (value) VALUES (?)', [0]);
                    $this->staleRefused = false;
                } catch (LogicException) {
                    $this->staleRefused = true;
                }
            } else {
                self::fail(sprintf('The model took "%s" where this level cannot.', $kind));
            }
        }
    }
}
