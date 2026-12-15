<?php

declare(strict_types=1);

namespace Shirakaba\Conformance\Tests;

use PDO;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Shirakaba\Database\Database;
use Shirakaba\Database\Writer;
use Shirakaba\Migrations\Migrator;
use Shirakaba\Queue\CreateJobsTable;
use Shirakaba\Queue\DatabaseQueue;
use Shirakaba\Queue\PushOptions;
use Shirakaba\Queue\Queue;
use Shirakaba\Queue\ReservedJob;
use Shirakaba\Queue\Testing\InMemoryQueue;
use Shirakaba\QueueRedis\RedisQueue;
use Shirakaba\Redis\RedisClient;
use Shirakaba\Time\FrozenClock;

/**
 * Replays traces of packages/queue/specifications/queue.qnt against each queue
 * (docs/research/evals/phase-3-quint.md). Each step runs the model's action on the queue and
 * compares what the queue returns with the model's outcome: which job a reservation takes and
 * its attempt, and whether acknowledge, release and fail succeed. Jobs carry the model's id in
 * their payload, so the queues' own ids do not matter.
 */
#[CoversNothing]
final class QueueModelTest extends TestCase
{
    private const string TRACES = __DIR__ . '/traces/queue';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function traces(): iterable
    {
        $files = glob(self::TRACES . '/*.itf.json');
        self::assertIsArray($files);
        foreach (['memory', 'database', 'redis'] as $queue) {
            foreach ($files as $file) {
                yield $queue . ' ' . basename($file, '.itf.json') => [$queue, $file];
            }
        }
    }

    #[DataProvider('traces')]
    public function testFollowsTheModel(string $kind, string $file): void
    {
        $clock = new FrozenClock('2026-12-16T00:00:00Z');
        [$queue, $db] = self::queue($kind, $clock);
        /** @var array<int, ReservedJob> $held reservations by the model's token */
        $held = [];
        $previous = null;
        foreach (Itf::states($file) as $index => $state) {
            self::assertIsArray($state);
            if ($previous === null) {
                $previous = $state;
                continue;
            }
            $outcome = Itf::map($state['outcome'] ?? null);
            $picks = Itf::map($state['mbt::nondetPicks'] ?? null);
            $kindOf = $outcome['kind'] ?? '';
            $where = sprintf('%s, step %s (%s)', basename($file), (string) $index, is_string($kindOf) ? $kindOf : '?');
            match ($kindOf) {
                'push' => self::pushed($queue, $kind, $db, $outcome, $picks, $where),
                'tick' => $clock->advance(Itf::int($outcome['job'] ?? null)),
                'reserve' => self::reserved(
                    $queue,
                    self::queues($picks),
                    $outcome,
                    $where,
                    $held,
                    Itf::int($previous['nextToken'] ?? null),
                ),
                'acknowledge', 'release', 'fail' => self::finished($queue, $kindOf, $outcome, $picks, $held, $where),
                default => self::fail('Unknown action in ' . $where),
            };
            $previous = $state;
        }
        self::assertNotNull($previous, 'The trace has states.');
    }

    /**
     * @param array<array-key, mixed> $outcome
     * @param array<array-key, mixed> $picks
     */
    private static function pushed(Queue $queue, string $kind, Writer $db, array $outcome, array $picks, string $where): void
    {
        $name = Itf::pick($picks, 'queue');
        $key = Itf::pick($picks, 'key');
        $options = new PushOptions(
            queue: is_string($name) ? $name : 'a',
            delay: max(0, Itf::int(Itf::pick($picks, 'delay'))),
            uniqueKey: is_string($key) && $key !== '' ? $key : null,
            maxAttempts: 2,
        );
        $accepted = $queue->push('job', (string) Itf::int($outcome['job'] ?? null), $db, $options);
        // The Redis queue cannot tell yet and drops a duplicate when it arrives (RedisQueue); the
        // next reservations show whether it did.
        if ($kind !== 'redis') {
            self::assertSame(
                $outcome['ok'] ?? null,
                $accepted,
                $where . ': the model ' . (($outcome['ok'] ?? false) === true ? 'accepts the job' : 'refuses a second job with the key'),
            );
        }
    }

    /**
     * @param non-empty-list<string> $queues
     * @param array<array-key, mixed> $outcome
     * @param array<int, ReservedJob> $held
     */
    private static function reserved(Queue $queue, array $queues, array $outcome, string $where, array &$held, int $token): void
    {
        $job = $queue->reserve($queues, 10);
        $expected = Itf::int($outcome['job'] ?? null);
        self::assertSame(
            $expected === 0 ? null : [$expected, Itf::int($outcome['attempt'] ?? null)],
            $job === null ? null : [(int) $job->payload, $job->attempt],
            $where . ': the model takes ' . ($expected === 0 ? 'nothing' : 'job ' . $expected),
        );
        if ($job !== null) {
            $held[$token] = $job;
        }
    }

    /**
     * @param array<array-key, mixed> $outcome
     * @param array<array-key, mixed> $picks
     * @param array<int, ReservedJob> $held
     */
    private static function finished(Queue $queue, string $kind, array $outcome, array $picks, array $held, string $where): void
    {
        $pair = Itf::map(Itf::pick($picks, 'held'));
        $tuple = Itf::map($pair['#tup'] ?? null);
        $job = $held[Itf::int($tuple[1] ?? null)] ?? null;
        self::assertNotNull($job, $where . ': a reservation the model handed out');
        $ok = match ($kind) {
            'acknowledge' => $queue->acknowledge($job),
            'release' => $queue->release($job, max(0, Itf::int(Itf::pick($picks, 'delay')))),
            default => $queue->fail($job, 'model'),
        };
        self::assertSame($outcome['ok'] ?? null, $ok, $where . ': the model says ' . (($outcome['ok'] ?? false) === true ? 'it succeeds' : 'it is refused'));
    }

    /**
     * @param array<array-key, mixed> $picks
     * @return non-empty-list<string>
     */
    private static function queues(array $picks): array
    {
        $names = Itf::strings(Itf::pick($picks, 'queues'));

        return $names === [] ? ['a'] : $names;
    }

    /**
     * @return array{Queue, Writer}
     */
    private static function queue(string $kind, FrozenClock $clock): array
    {
        // A file, since the database queue opens connections of its own.
        $file = tempnam(sys_get_temp_dir(), 'shirakaba-queue-model-');
        self::assertIsString($file);
        $database = new Database(static fn (): PDO => PDO::connect('sqlite:' . $file));
        $connection = $database->connect();
        $db = $connection->writer();
        if ($kind === 'memory') {
            return [new InMemoryQueue($clock), $db];
        }
        if ($kind === 'database') {
            new Migrator($connection, ['jobs' => new CreateJobsTable()])->migrate();

            return [new DatabaseQueue($database, $clock, notify: false), $db];
        }
        $url = getenv('SHIRAKABA_TEST_REDIS_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('Set SHIRAKABA_TEST_REDIS_URL (composer test:databases) to replay the traces against Redis.');
        }

        return [new RedisQueue(RedisClient::fromUrl($url), $clock, 'shirakaba:model:' . bin2hex(random_bytes(4)) . ':'), $db];
    }
}
