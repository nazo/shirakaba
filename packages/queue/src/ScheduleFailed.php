<?php

declare(strict_types=1);

namespace Shirakaba\Queue;

use RuntimeException;
use Throwable;

/**
 * Thrown by Schedule::run() after the run when some due tasks failed to build or push their job
 * (design/10-background-work.md). Each failed task's claim was rolled back, so another run in the
 * same minute may still push it, and the other due tasks were pushed regardless.
 */
final class ScheduleFailed extends RuntimeException
{
    /**
     * @param list<string> $pushed the tasks pushed by this run
     * @param non-empty-array<string, Throwable> $failures task name => what it threw
     */
    public function __construct(
        public readonly array $pushed,
        public readonly array $failures,
    ) {
        $first = $failures[array_key_first($failures)];
        parent::__construct(
            sprintf('Scheduled tasks failed: %s.', implode(', ', array_map(
                static fn (string $task, Throwable $error): string => $task . ' (' . $error->getMessage() . ')',
                array_keys($failures),
                $failures,
            ))),
            previous: $first,
        );
    }
}
