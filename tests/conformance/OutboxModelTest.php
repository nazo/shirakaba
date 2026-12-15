<?php

declare(strict_types=1);

namespace Shirakaba\Conformance\Tests;

use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shirakaba\Database\Database;
use Shirakaba\Database\Reader;
use Shirakaba\Database\Testing\TestDatabases;
use Shirakaba\Database\Transaction;
use Shirakaba\Database\Writer;
use Shirakaba\Migrations\Migrator;
use Shirakaba\Query\Insert;
use Shirakaba\Queue\CreateInboxTable;
use Shirakaba\Queue\CreateJobsTable;
use Shirakaba\Queue\DatabaseQueue;
use Shirakaba\Queue\Inbox;
use Shirakaba\Queue\JobRunner;
use Shirakaba\Queue\Jobs;
use Shirakaba\Queue\PushOptions;
use Shirakaba\Queue\ReservedJob;
use Shirakaba\Queue\RetryPolicy;
use Shirakaba\Time\FrozenClock;

/**
 * Replays traces of packages/queue/specifications/outbox.qnt against DatabaseQueue, JobRunner
 * and Inbox on SQLite, MySQL and PostgreSQL (docs/research/evals/phase-3-quint.md). An order and
 * its job are written in one transaction; a worker runs the job through JobRunner, or, for a
 * crash, reserves it and stops before or after the handler's transaction commits. After every
 * step the committed orders, the charges and the jobs must be the model's, and after the trace
 * every committed order must end charged once or with its job failed.
 */
#[CoversNothing]
final class OutboxModelTest extends TestCase
{
    private const string TRACES = __DIR__ . '/traces/outbox';
    private const int LEASE = 10;
    private const int RETRY = 10;
    private const int MAX_ATTEMPTS = 3;

    /** Whether the next handler run throws, as the model's "fail". */
    private bool $declines = false;

    /**
     * @return iterable<string, array{Database, string}>
     */
    public static function traces(): iterable
    {
        // A file, since the database queue opens connections of its own.
        $file = tempnam(sys_get_temp_dir(), 'shirakaba-outbox-');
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
        $setup = $database->connect();
        $db = $setup->writer();
        foreach (['model_orders', 'model_charges', 'shirakaba_jobs', 'shirakaba_inbox', 'shirakaba_migrations'] as $table) {
            $db->execute('DROP TABLE IF EXISTS ' . $table);
        }
        $db->execute('CREATE TABLE model_orders (id INTEGER NOT NULL PRIMARY KEY)');
        $db->execute('CREATE TABLE model_charges (order_id INTEGER NOT NULL)');
        new Migrator($setup, ['jobs' => new CreateJobsTable(), 'inbox' => new CreateInboxTable()])->migrate();

        $clock = new FrozenClock('2026-12-16T00:00:00Z');
        $queue = new DatabaseQueue($database, $clock, notify: false);
        $app = $database->connect()->writer();
        $worker = $database->connect()->writer();
        $observer = $database->connect()->reader();
        $jobs = new Jobs($queue)->handle(
            OutboxCharge::class,
            fn (OutboxCharge $job) => $this->charge($worker, $job->order, $clock),
            name: 'charge',
        );
        $runner = new JobRunner($jobs, new RetryPolicy(self::RETRY, self::RETRY, 0.0));
        $name = basename($file);

        foreach (Itf::states($file) as $index => $state) {
            $outcome = Itf::map($state['outcome'] ?? null);
            $kind = $outcome['kind'] ?? '';
            $order = Itf::int($outcome['order'] ?? 0);
            $picks = Itf::map($state['mbt::nondetPicks'] ?? null);
            $at = sprintf('%s, state %d (%s)', $name, $index, is_string($kind) ? $kind : '');
            if ($kind === 'commit' || $kind === 'rollback') {
                $this->place($app, $jobs, $order, $kind === 'commit');
            } elseif ($kind === 'tick') {
                $clock->advance($order);
            } elseif ($kind === 'work') {
                $result = Itf::pick($picks, 'result');
                $job = $this->work($runner, $queue, $worker, $clock, is_string($result) ? $result : '');
                self::assertSame(
                    [$order, Itf::int($outcome['attempt'] ?? 0)],
                    $job === null ? [0, 0] : [self::orderOf($job), $job->attempt],
                    $at . ': the job a worker took',
                );
            }
            self::assertSame(self::expected($state), self::actual($observer), $at);
        }

        // Every committed order ends charged once or with its job failed, once workers run.
        $clock->advance(1000);
        $this->declines = false;
        while ($runner->runNext(['default'], self::LEASE) !== null) {
            // Run until no job is due.
        }
        $final = self::actual($observer);
        self::assertSame([], array_filter($final['jobs'], static fn (array $job): bool => $job[0] !== 'failed'), $name . ': jobs left after the workers ran');
        foreach ($final['orders'] as $placed) {
            $charges = $final['charges'][$placed] ?? 0;
            if (isset($final['jobs'][$placed])) {
                self::assertLessThanOrEqual(1, $charges, sprintf('%s: order %d, whose job failed', $name, $placed));
            } else {
                self::assertSame(1, $charges, sprintf('%s: order %d', $name, $placed));
            }
        }
    }

    private function place(Writer $app, Jobs $jobs, int $order, bool $commit): void
    {
        $work = static function (Transaction $tx) use ($jobs, $order, $commit): void {
            Insert::into('model_orders')->values(['id' => $order])->execute($tx);
            $jobs->push(new OutboxCharge($order), $tx, new PushOptions(maxAttempts: self::MAX_ATTEMPTS));
            if (!$commit) {
                throw new RuntimeException('Rolled back by the model.');
            }
        };
        if ($commit) {
            $app->transaction($work);

            return;
        }
        try {
            $app->transaction($work);
            self::fail('The transaction did not roll back.');
        } catch (RuntimeException $rolledBack) {
            self::assertSame('Rolled back by the model.', $rolledBack->getMessage());
        }
    }

    /**
     * "succeed" and "fail" run the next job through JobRunner; "crashBefore" reserves it and stops
     * before the handler, "crashAfter" after the handler's transaction committed, so neither
     * acknowledges nor releases it.
     */
    private function work(JobRunner $runner, DatabaseQueue $queue, Writer $worker, FrozenClock $clock, string $result): ?ReservedJob
    {
        if ($result === 'succeed' || $result === 'fail') {
            $this->declines = $result === 'fail';

            return $runner->runNext(['default'], self::LEASE)[0] ?? null;
        }
        $job = $queue->reserve(['default'], self::LEASE);
        if ($job !== null && $result === 'crashAfter') {
            $this->declines = false;
            $this->charge($worker, self::orderOf($job), $clock);
        }

        return $job;
    }

    /**
     * The handler: charges the order once per Inbox key, in the worker's transaction.
     */
    private function charge(Writer $worker, int $order, FrozenClock $clock): void
    {
        if ($this->declines) {
            throw new RuntimeException('The payment provider declined.');
        }
        $worker->transaction(static fn (Transaction $tx): mixed => Inbox::once(
            $tx,
            'charge:' . $order,
            static fn (): bool => Insert::into('model_charges')->values(['order_id' => $order])->execute($tx) > 0,
            clock: $clock,
        ));
    }

    private static function orderOf(ReservedJob $job): int
    {
        $payload = json_decode($job->payload, true, flags: JSON_THROW_ON_ERROR);

        return is_array($payload) && is_int($payload['order'] ?? null) ? $payload['order'] : 0;
    }

    /**
     * The model's orders, charges and jobs; a done job has been deleted, and a waiting or
     * running one is pending, since the queue model covers leases.
     *
     * @param array<array-key, mixed> $state
     * @return array{orders: list<int>, charges: array<int, int>, jobs: array<int, array{string, int}>}
     */
    private static function expected(array $state): array
    {
        $orders = Itf::ints(Itf::map($state['orders'] ?? null)['#set'] ?? []);
        sort($orders);
        $charges = [];
        foreach (Itf::entries($state['charges'] ?? null) as [$order, $count]) {
            if (Itf::int($count) > 0) {
                $charges[Itf::int($order)] = Itf::int($count);
            }
        }
        ksort($charges);
        $jobs = [];
        foreach (Itf::entries($state['jobs'] ?? null) as [$order, $job]) {
            $job = Itf::map($job);
            $status = $job['state'] ?? null;
            if ($status !== 'done') {
                $jobs[Itf::int($order)] = [$status === 'failed' ? 'failed' : 'pending', Itf::int($job['attempts'] ?? 0)];
            }
        }
        ksort($jobs);

        return ['orders' => $orders, 'charges' => $charges, 'jobs' => $jobs];
    }

    /**
     * @return array{orders: list<int>, charges: array<int, int>, jobs: array<int, array{string, int}>}
     */
    private static function actual(Reader $db): array
    {
        $orders = array_map(static fn (array $row): int => Itf::int($row['id'] ?? 0), $db->fetchAll('SELECT id FROM model_orders ORDER BY id'));
        $charges = [];
        foreach ($db->fetchAll('SELECT order_id, COUNT(*) AS n FROM model_charges GROUP BY order_id ORDER BY order_id') as $row) {
            $charges[Itf::int($row['order_id'] ?? 0)] = Itf::int($row['n'] ?? 0);
        }
        $jobs = [];
        foreach ($db->fetchAll('SELECT payload, attempts, failed_at FROM shirakaba_jobs') as $row) {
            $payload = json_decode(is_string($row['payload'] ?? null) ? $row['payload'] : '{}', true, flags: JSON_THROW_ON_ERROR);
            $order = is_array($payload) ? Itf::int($payload['order'] ?? 0) : 0;
            $jobs[$order] = [($row['failed_at'] ?? null) === null ? 'pending' : 'failed', Itf::int($row['attempts'] ?? 0)];
        }
        ksort($jobs);

        return ['orders' => $orders, 'charges' => $charges, 'jobs' => $jobs];
    }
}
