<?php

declare(strict_types=1);

namespace Shirakaba\Database\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Shirakaba\Database\Database;
use Shirakaba\Database\Observe\DatabaseEvent;
use Shirakaba\Database\Observe\EventSink;
use Shirakaba\Database\TransactionBoundary;
use Shirakaba\Database\Writer;

#[CoversClass(TransactionBoundary::class)]
final class TransactionBoundaryTest extends TestCase
{
    public function testSavepointsAndRejectedRetries(): void
    {
        $events = new class implements EventSink {
            /** @var list<string> */
            public array $log = [];

            public function record(DatabaseEvent $event): void
            {
                if ($event instanceof TransactionBoundary) {
                    $this->log[] = $event->operation . $event->depth;
                }
            }
        };
        $lease = new Database(static fn (): \PDO => new \PDO('sqlite::memory:'))->lease($events);
        $lease
            ->connection
            ->writer()
            ->transaction(static function (Writer $db): void {
                try {
                    $db->transaction(static fn () => throw new \RuntimeException('rollback'));
                } catch (\RuntimeException $e) {
                    self::assertSame('rollback', $e->getMessage());
                }
                try {
                    $db->transaction(static fn () => 1, retries: 1);
                    self::fail('Nested retries must be refused.');
                } catch (\LogicException $e) {
                    self::assertStringContainsString('outermost', $e->getMessage());
                }
            });
        $lease->connection->pdo->beginTransaction();
        $lease->release();
        self::assertSame(['begin1', 'begin2', 'rollback2', 'commit1', 'rollback1'], $events->log);
    }
}
