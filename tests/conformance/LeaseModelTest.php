<?php

declare(strict_types=1);

namespace Shirakaba\Conformance\Tests;

use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shirakaba\Database\Database;
use Shirakaba\Database\Error\DatabaseError;
use Shirakaba\Database\Lease;
use Shirakaba\Database\Reader;
use Shirakaba\Database\Transaction;

/**
 * Replays traces of packages/database/specifications/leases.qnt against a reusing Database on
 * PostgreSQL, the database with session settings (docs/research/evals/phase-3-quint.md). The
 * model's connections are matched with server processes by pg_backend_pid(); a transaction that
 * fails to commit inserts a duplicate under a deferred unique constraint. Every statement must see
 * the setting its lease asked for, and a Reader kept after its lease must refuse to run.
 */
#[CoversNothing]
final class LeaseModelTest extends TestCase
{
    private const string TRACES = __DIR__ . '/traces/leases';
    private const string SETTING = 'app.tenant';

    /** @var array<int, Lease> by the model's lease */
    private array $leases = [];

    /** @var array<int, Reader> kept from each lease, for stale use */
    private array $readers = [];

    /** @var array<int, int> the model's connections => server process ids */
    private array $pids = [];

    /**
     * @return iterable<string, array{string}>
     */
    public static function traces(): iterable
    {
        $traces = glob(self::TRACES . '/*.itf.json');
        self::assertIsArray($traces);
        foreach ($traces as $trace) {
            yield basename($trace, '.itf.json') => [$trace];
        }
    }

    #[DataProvider('traces')]
    public function testFollowsTheModel(string $file): void
    {
        $dsn = getenv('SHIRAKABA_TEST_PGSQL_DSN');
        if (!is_string($dsn) || $dsn === '') {
            self::markTestSkipped('Set SHIRAKABA_TEST_PGSQL_DSN (composer test:databases) to replay the traces against PostgreSQL.');
        }
        $user = getenv('SHIRAKABA_TEST_PGSQL_USER');
        $password = getenv('SHIRAKABA_TEST_PGSQL_PASSWORD');
        $connect = static fn (): PDO => PDO::connect($dsn, is_string($user) ? $user : null, is_string($password) ? $password : null);
        $setup = new Database($connect)->connect()->writer();
        $setup->execute('DROP TABLE IF EXISTS model_deferred');
        $setup->execute('CREATE TABLE model_deferred (id INTEGER, CONSTRAINT model_deferred_once UNIQUE (id) DEFERRABLE INITIALLY DEFERRED)');
        $database = new Database($connect, reuse: true);
        $name = basename($file);
        try {
            foreach (Itf::states($file) as $index => $state) {
                $this->step($database, $state, sprintf('%s, state %d', $name, $index));
            }
        } finally {
            foreach ($this->leases as $lease) {
                $lease->release();
            }
        }
    }

    /**
     * @param array<array-key, mixed> $state
     */
    private function step(Database $database, array $state, string $at): void
    {
        $outcome = Itf::map($state['outcome'] ?? null);
        $kind = $outcome['kind'] ?? '';
        $l = Itf::int($outcome['lease'] ?? 0);
        $saw = $outcome['saw'] ?? '';
        $leases = [];
        foreach (Itf::entries($state['leases'] ?? null) as [$id, $lease]) {
            $leases[Itf::int($id)] = Itf::map($lease);
        }
        if ($kind === 'lease') {
            $lease = $database->lease();
            $this->leases[$l] = $lease;
            $this->readers[$l] = $lease->connection->reader();
            $statement = $lease->connection->pdo->query('SELECT pg_backend_pid()');
            self::assertNotFalse($statement);
            $pid = $statement->fetchColumn();
            $pdo = Itf::int($leases[$l]['pdo'] ?? 0);
            if (isset($this->pids[$pdo])) {
                self::assertSame($this->pids[$pdo], $pid, $at . ': the connection reused');
            } else {
                self::assertNotContains($pid, $this->pids, $at . ': a new connection');
                self::assertIsInt($pid);
                $this->pids[$pdo] = $pid;
            }
        } elseif ($kind === 'choose') {
            $this->lease($l)->connection->setSetting(self::SETTING, is_string($saw) ? $saw : '');
        } elseif ($kind === 'query') {
            self::assertSame($saw, $this->current($this->reader($l)), $at . ': the setting a statement saw');
        } elseif ($kind === 'commit' || $kind === 'rollback' || $kind === 'fail') {
            $this->transaction($this->lease($l), is_string($saw) ? $saw : '', $kind, $at);
        } elseif ($kind === 'release') {
            $this->lease($l)->release();
        } elseif ($kind === 'stale') {
            try {
                $this->current($this->reader($l));
                self::fail($at . ': a Reader of a released lease ran a statement');
            } catch (LogicException) {
                // Refused, as the model says.
            }
        }
    }

    private function transaction(Lease $lease, string $value, string $end, string $at): void
    {
        try {
            $lease
                ->connection
                ->writer()
                ->transaction(function (Transaction $tx) use ($lease, $value, $end, $at): void {
                    $lease->connection->setSetting(self::SETTING, $value);
                    self::assertSame($value, $this->current($tx), $at . ': the setting inside the transaction');
                    if ($end === 'rollback') {
                        throw new RuntimeException('Rolled back by the model.');
                    }
                    if ($end === 'fail') {
                        $tx->execute('INSERT INTO model_deferred (id) VALUES (1), (1)');
                    }
                });
            self::assertSame('commit', $end, $at . ': the transaction committed');
        } catch (DatabaseError $error) {
            self::assertSame('fail', $end, $at . ': ' . $error->getMessage());
        } catch (RuntimeException $error) {
            self::assertSame('rollback', $end, $at . ': ' . $error->getMessage());
        }
    }

    private function lease(int $l): Lease
    {
        return $this->leases[$l] ?? self::fail(sprintf('The model used lease %d before leasing it.', $l));
    }

    private function reader(int $l): Reader
    {
        return $this->readers[$l] ?? self::fail(sprintf('The model used lease %d before leasing it.', $l));
    }

    private function current(Reader $db): string
    {
        $value = $db->fetchValue('SELECT current_setting(?, true)', [self::SETTING]);

        return is_string($value) ? $value : '';
    }
}
