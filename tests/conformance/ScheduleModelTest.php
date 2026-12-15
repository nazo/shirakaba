<?php

declare(strict_types=1);

namespace Shirakaba\Conformance\Tests;

use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Shirakaba\Database\Database;
use Shirakaba\Database\Testing\TestDatabases;
use Shirakaba\Migrations\Migrator;
use Shirakaba\Queue\CreateScheduleTable;
use Shirakaba\Queue\Jobs;
use Shirakaba\Queue\Schedule;
use Shirakaba\Queue\ScheduleFailed;
use Shirakaba\Queue\Testing\InMemoryQueue;
use Shirakaba\Time\FrozenClock;

/**
 * Replays traces of packages/queue/specifications/schedule.qnt against Schedule on SQLite, MySQL
 * and PostgreSQL (docs/research/evals/phase-3-quint.md). Each run step calls run() with the tasks
 * the model makes fail throwing from their job's builder; the tasks it pushed, the jobs that
 * reached the queue and the tasks that failed must be the model's.
 */
#[CoversNothing]
final class ScheduleModelTest extends TestCase
{
    private const string TRACES = __DIR__ . '/traces/schedule';

    /** @var list<string> */
    private array $failing = [];

    /**
     * @return iterable<string, array{Database, string}>
     */
    public static function traces(): iterable
    {
        $file = tempnam(sys_get_temp_dir(), 'shirakaba-schedule-');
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
        $connection = $database->connect();
        $db = $connection->writer();
        $db->execute('DROP TABLE IF EXISTS shirakaba_schedule_runs');
        $db->execute('DROP TABLE IF EXISTS shirakaba_migrations');
        new Migrator($connection, ['schedule' => new CreateScheduleTable()])->migrate();
        $clock = new FrozenClock('2026-12-17T00:00:10Z');
        $queue = new InMemoryQueue($clock);
        $jobs = new Jobs($queue)->handle(ScheduledTask::class, static function (): void {}, name: 'scheduled');
        $schedule = new Schedule($jobs);
        foreach (['even' => '*/2 * * * *', 'minutely' => '* * * * *'] as $task => $cron) {
            $schedule->job($task, $cron, fn (DateTimeImmutable $slot): object => in_array($task, $this->failing, true)
                ? throw new RuntimeException($task)
                : new ScheduledTask($task, (int) $slot->format('i')));
        }
        $name = basename($file);
        foreach (Itf::states($file) as $index => $state) {
            $outcome = Itf::map($state['outcome'] ?? null);
            $at = sprintf('%s, state %d', $name, $index);
            if (($outcome['kind'] ?? '') === 'tick') {
                $clock->advance(60);
            } elseif (($outcome['kind'] ?? '') === 'run') {
                $this->failing = Itf::strings(Itf::pick(Itf::map($state['mbt::nondetPicks'] ?? null), 'failing'));
                $minute = (int) $clock->now()->format('i');
                $failed = [];
                try {
                    $pushed = $schedule->run($db, $clock);
                } catch (ScheduleFailed $error) {
                    $pushed = $error->pushed;
                    $failed = array_keys($error->failures);
                }
                $queued = [];
                while (($job = $queue->reserve(['default'], 60)) !== null) {
                    $payload = json_decode($job->payload, true, flags: JSON_THROW_ON_ERROR);
                    self::assertIsArray($payload);
                    self::assertSame($minute, $payload['minute'] ?? null, $at);
                    $queued[] = $payload['task'] ?? null;
                    $queue->acknowledge($job);
                }
                $expected = self::names($outcome['pushed'] ?? null);
                self::assertSame($expected, $queued, $at . ': jobs queued');
                self::assertSame($expected, $pushed, $at . ': tasks run() reports');
                self::assertSame(self::names($outcome['failed'] ?? null), $failed, $at . ': tasks that failed');
            }
        }
    }

    /**
     * @return list<string>
     */
    private static function names(mixed $list): array
    {
        return array_values(array_filter(Itf::map($list), is_string(...)));
    }
}
