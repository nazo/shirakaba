<?php

declare(strict_types=1);

namespace Shirakaba\Conformance\Tests;

use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shirakaba\Conformance\Tests\Faults\Faults;
use Shirakaba\Core\AppBuilder;
use Shirakaba\Core\Testing\TestClient;
use Shirakaba\Database\Database;
use Shirakaba\Database\Transaction;
use Shirakaba\Database\Writer;
use Shirakaba\DatabaseBridge\DatabaseMiddleware;
use Shirakaba\DatabaseBridge\Db;
use Shirakaba\Json\Json;
use Shirakaba\Mailer\Address;
use Shirakaba\Mailer\Email;
use Shirakaba\Mailer\Testing\RecordingMailer;
use Shirakaba\Migrations\Migrator;
use Shirakaba\Query\Insert;
use Shirakaba\Queue\CreateInboxTable;
use Shirakaba\Queue\CreateJobsTable;
use Shirakaba\Queue\CreateScheduleTable;
use Shirakaba\Queue\DatabaseQueue;
use Shirakaba\Queue\Inbox;
use Shirakaba\Queue\JobRunner;
use Shirakaba\Queue\Jobs;
use Shirakaba\Queue\RetryPolicy;
use Shirakaba\Queue\Schedule;
use Shirakaba\Queue\ScheduleFailed;
use Shirakaba\Time\FrozenClock;
use Throwable;

/**
 * Fails each database operation of a scenario in turn, once or from there on, and checks what
 * must hold whatever failed (docs/research/evals/phase-3-faults.md): a request's writes, its
 * queued job and its mail after the commit happen together or not at all, and the next request
 * works; a job's effect happens exactly once and the job is not lost; a scheduled task is pushed
 * once per minute and a later run pushes what a failed one did not.
 */
#[CoversNothing]
final class FaultInjectionTest extends TestCase
{
    private Faults $faults;
    private string $file;

    protected function setUp(): void
    {
        $this->faults = new Faults();
        $file = tempnam(sys_get_temp_dir(), 'shirakaba-faults-');
        self::assertIsString($file);
        $this->file = $file;
        $connection = $this->clean()->connect();
        new Migrator($connection, [
            'jobs' => new CreateJobsTable(),
            'inbox' => new CreateInboxTable(),
            'schedule' => new CreateScheduleTable(),
        ])->migrate();
        $db = $connection->writer();
        $db->execute('CREATE TABLE orders (id INTEGER PRIMARY KEY, title TEXT NOT NULL)');
        $db->execute('CREATE TABLE charges (order_id INTEGER NOT NULL)');
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    /**
     * @return iterable<string, array{bool, bool}>
     */
    public static function modes(): iterable
    {
        foreach ([false, true] as $gone) {
            foreach ([false, true] as $reuse) {
                yield ($gone ? 'gone' : 'once') . ($reuse ? ', reused' : '') => [$gone, $reuse];
            }
        }
    }

    /**
     * POST /orders inserts an order and pushes its job in a transaction and sends a mail after
     * the commit. Whatever fails, the three happen together or not at all, the answer says
     * which, and the next request succeeds.
     */
    #[DataProvider('modes')]
    public function testARequestIsAllOrNothing(bool $gone, bool $reuse): void
    {
        $mailer = new RecordingMailer();
        $client = $this->orders($mailer, $reuse);
        $operations = $this->operationsOf(static fn () => $client->post('/orders'));
        $violations = [];
        for ($at = 1; $at <= $operations; $at++) {
            $before = $this->totals($mailer);
            $this->faults->inject($at, $gone);
            try {
                $status = $client->post('/orders')->getStatusCode();
            } catch (Throwable $error) {
                $status = $error::class;
            }
            $this->faults->off();
            $done = array_map(static fn (int $after, int $was): int => $after - $was, $this->totals($mailer), $before);
            $where = sprintf('operation %d (%s)', $at, $this->faults->operations[$at - 1] ?? '?');
            if ($done !== [0, 0, 0] && $done !== [1, 1, 1]) {
                $violations[] = sprintf('%s: orders, jobs and mails changed by %s', $where, implode(', ', $done));
            }
            if (($done === [1, 1, 1]) !== ($status === 201)) {
                $violations[] = sprintf('%s: answered %s after changing %s', $where, $status, implode(', ', $done));
            }
            $before = $this->totals($mailer);
            $next = $client->post('/orders')->getStatusCode();
            if ($next !== 201 || $this->totals($mailer) !== array_map(static fn (int $n): int => $n + 1, $before)) {
                $violations[] = sprintf('%s: the next request answered %d', $where, $next);
            }
        }

        self::assertSame([], $violations, sprintf('%d operations per request', $operations));
    }

    /**
     * A worker runs a job whose handler charges an order through Inbox::once(). A failed run is
     * retried, a worker that dies is replaced, and once the database works again the order is
     * charged exactly once and the job is gone.
     */
    #[DataProvider('modes')]
    public function testAJobIsNeitherLostNorRepeated(bool $gone, bool $reuse): void
    {
        $clock = new FrozenClock('2026-12-18T00:00:00Z');
        $database = new Database(fn (): PDO => $this->faults->connect($this->file), reuse: $reuse);
        $order = 0;
        $operations = $this->operationsOf(function () use ($database, $clock, &$order): void {
            $this->push(++$order, $clock);
            $this->worker($database, $clock)->runNext(['default'], 10);
        });
        $violations = [];
        for ($at = 1; $at <= $operations; $at++) {
            $this->push(++$order, $clock);
            $this->faults->inject($at, $gone);
            try {
                $this->worker($database, $clock)->runNext(['default'], 10);
            } catch (Throwable) {
                // The worker process dies; another one takes over below.
            }
            $this->faults->off();
            $where = sprintf('operation %d (%s)', $at, $this->faults->operations[$at - 1] ?? '?');
            for ($round = 0; $round < 5; $round++) {
                $clock->advance(3600);
                $this->worker($database, $clock)->runPending(['default']);
            }
            $charges = $this->value('SELECT COUNT(*) FROM charges WHERE order_id = ?', [$order]);
            $jobs = $this->value('SELECT COUNT(*) FROM shirakaba_jobs');
            if ($charges !== 1 || $jobs !== 0) {
                $violations[] = sprintf('%s: order charged %d times, %d jobs left', $where, $charges, $jobs);
            }
        }

        self::assertSame([], $violations, sprintf('%d operations per job', $operations));
    }

    /**
     * Two tasks are due every minute. Whatever fails in a run, a second run in the same minute
     * pushes what the first did not, and no task is pushed twice.
     */
    #[DataProvider('modes')]
    public function testAScheduledTaskRunsOncePerMinute(bool $gone, bool $reuse): void
    {
        $clock = new FrozenClock('2026-12-18T00:00:00Z');
        $database = new Database(fn (): PDO => $this->faults->connect($this->file), reuse: $reuse);
        $queue = new DatabaseQueue($this->clean(), $clock, notify: false);
        $jobs = new Jobs($queue)->handle(ScheduledTask::class, static function (): void {}, name: 'scheduled');
        $schedule = new Schedule($jobs);
        foreach (['first', 'second'] as $task) {
            $schedule->job($task, '* * * * *', static fn (DateTimeImmutable $slot): object => new ScheduledTask($task, (int) $slot->format('i')));
        }
        $run = static function () use ($schedule, $database, $clock): void {
            $lease = $database->lease();
            try {
                $schedule->run($lease->connection->writer(), $clock);
            } catch (ScheduleFailed) {
                // Reported by schedule:run; the next run takes the tasks it did not push.
            } finally {
                $lease->release();
            }
        };
        $operations = $this->operationsOf($run);
        $violations = [];
        for ($at = 1; $at <= $operations; $at++) {
            $clock->advance(60);
            $this->faults->inject($at, $gone);
            try {
                $run();
            } catch (Throwable) {
                // The process dies; cron starts another next minute, or another server runs now.
            }
            $this->faults->off();
            $run();
            $where = sprintf('operation %d (%s)', $at, $this->faults->operations[$at - 1] ?? '?');
            $minute = (int) $clock->now()->format('i');
            $pushed = $this->value('SELECT COUNT(*) FROM shirakaba_jobs WHERE payload LIKE ?', ['%"minute":' . $minute . '}']);
            $claimed = $this->value('SELECT COUNT(*) FROM shirakaba_schedule_runs WHERE slot LIKE ?', [sprintf('%%:%02d:00%%', $minute)]);
            if ($pushed !== 2 || $claimed !== 2) {
                $violations[] = sprintf('%s: %d jobs pushed and %d slots claimed for the minute', $where, $pushed, $claimed);
            }
        }

        self::assertSame([], $violations, sprintf('%d operations per run', $operations));
    }

    private function orders(RecordingMailer $mailer, bool $reuse): TestClient
    {
        $database = new Database(fn (): PDO => $this->faults->connect($this->file), reuse: $reuse);
        $jobs = new Jobs(new DatabaseQueue($this->clean(), notify: false))->handle(OutboxCharge::class, static function (): void {}, name: 'charge');
        $app = new AppBuilder();
        $app->middleware(new DatabaseMiddleware($database));
        $app->post('/orders', static function (#[Db] Writer $db) use ($jobs, $mailer): Json {
            $id = $db->transaction(static function (Transaction $tx) use ($jobs, $mailer): int {
                Insert::into('orders')->values(['title' => 'Order'])->execute($tx);
                $id = $tx->fetchValue('SELECT MAX(id) FROM orders');
                $id = is_numeric($id) ? (int) $id : 0;
                $jobs->push(new OutboxCharge($id), $tx);
                $tx->afterCommit(static fn () => $mailer->send(
                    new Email(new Address('shop@example.com'), [new Address('ada@example.com')], 'Order ' . $id, 'Thanks.'),
                ));

                return $id;
            });

            return new Json(['id' => $id], 201);
        })->public();

        return new TestClient($app->build());
    }

    private function worker(Database $database, FrozenClock $clock): JobRunner
    {
        $jobs = new Jobs(new DatabaseQueue($database, $clock, notify: false))->handle(
            OutboxCharge::class,
            function (OutboxCharge $job) use ($database, $clock): void {
                $lease = $database->lease();
                try {
                    $lease
                        ->connection
                        ->writer()
                        ->transaction(static fn (Transaction $tx): mixed => Inbox::once(
                            $tx,
                            'charge:' . $job->order,
                            static fn (): bool => Insert::into('charges')->values(['order_id' => $job->order])->execute($tx) > 0,
                            clock: $clock,
                        ));
                } finally {
                    $lease->release();
                }
            },
            name: 'charge',
        );

        return new JobRunner($jobs, new RetryPolicy(1, 1, 0.0));
    }

    private function push(int $order, FrozenClock $clock): void
    {
        $jobs = new Jobs(new DatabaseQueue($this->clean(), $clock, notify: false))->handle(OutboxCharge::class, static function (): void {}, name: 'charge');
        $jobs->push(new OutboxCharge($order), $this->clean()->connect()->writer());
    }

    /**
     * How many operations a scenario sends when nothing fails.
     */
    private function operationsOf(\Closure $scenario): int
    {
        $this->faults->inject(PHP_INT_MAX, false);
        $scenario();
        $count = $this->faults->count;
        $this->faults->off();
        self::assertGreaterThan(0, $count);

        return $count;
    }

    /**
     * @return list<int> orders, jobs and mails so far
     */
    private function totals(RecordingMailer $mailer): array
    {
        return [$this->value('SELECT COUNT(*) FROM orders'), $this->value('SELECT COUNT(*) FROM shirakaba_jobs'), count($mailer->sent())];
    }

    /**
     * @param literal-string $sql
     * @param list<int|string> $parameters
     */
    private function value(string $sql, array $parameters = []): int
    {
        $value = $this->clean()->connect()->reader()->fetchValue($sql, $parameters);

        return is_numeric($value) ? (int) $value : -1;
    }

    private function clean(): Database
    {
        return new Database(fn (): PDO => PDO::connect('sqlite:' . $this->file));
    }
}
