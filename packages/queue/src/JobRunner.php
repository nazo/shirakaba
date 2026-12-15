<?php

declare(strict_types=1);

namespace Shirakaba\Queue;

use Shirakaba\Core\Observe\Observer;
use Shirakaba\Core\Scope\Cancellation;
use Shirakaba\Core\Scope\ScopedWork;
use Shirakaba\Queue\Internal\JobAttempt;
use Throwable;

/**
 * Runs jobs: reserves one, decodes it, calls its handler, and acknowledges, retries or
 * fails it (design/10-background-work.md). The worker command and tests share it.
 *
 * Each job runs in its own RequestScope (ScopedWork), so request-scoped services such as a
 * database connection are leased for the job and released after it, and the observers see
 * it like a request: method "JOB", route the job's type name, status 200 when it succeeded,
 * 503 when it will be retried and 500 on permanent failure or loss of the lease. The trace continues the
 * request that pushed the job.
 */
final readonly class JobRunner
{
    /**
     * @param list<Observer> $observers
     */
    public function __construct(
        private Jobs $jobs,
        private RetryPolicy $retries = new RetryPolicy(),
        private array $observers = [],
    ) {}

    /**
     * The queue jobs are taken from.
     */
    public function queue(): Queue
    {
        return $this->jobs->queue;
    }

    /**
     * Runs the next due job, if any.
     *
     * @param non-empty-list<string> $queues
     * @param positive-int $leaseSeconds longer than any job takes; an expired lease lets
     *                                   another worker run the job again
     * @return array{ReservedJob, JobOutcome, ?Throwable}|null null when no job was due
     * @phpstan-impure io.db, reads-global.locale
     */
    public function runNext(array $queues = ['default'], int $leaseSeconds = 300, Cancellation $cancellation = new Cancellation()): ?array
    {
        $queue = $this->jobs->queue;
        $job = $queue->reserve($queues, $leaseSeconds);
        if ($job === null) {
            return null;
        }

        $attempt = new JobAttempt($this->jobs, $job, $this->retries);
        $error = ScopedWork::run(
            $this->observers,
            'JOB',
            $this->jobs->classOf($job->type) === null ? 'unknown' : $job->type,
            $cancellation,
            $attempt->handle(...),
            $job->traceparent === null ? [] : ['traceparent' => $job->traceparent],
            $attempt->status(...),
            $attempt->finish(...),
        );

        return [$job, $attempt->outcome, $attempt->cause($error)];
    }

    /**
     * Runs due jobs until none is left or $limit ran, for tests and scripts.
     *
     * @param non-empty-list<string> $queues
     * @return int how many jobs ran
     * @phpstan-impure io.db, reads-global.locale
     */
    public function runPending(array $queues = ['default'], int $limit = 1000): int
    {
        $ran = 0;
        while ($ran < $limit && $this->runNext($queues) !== null) {
            $ran++;
        }

        return $ran;
    }
}
