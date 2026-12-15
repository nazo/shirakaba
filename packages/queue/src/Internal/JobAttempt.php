<?php

declare(strict_types=1);

namespace Shirakaba\Queue\Internal;

use Shirakaba\Core\Scope\RequestScope;
use Shirakaba\Json\JsonMapper;
use Shirakaba\Queue\JobFailed;
use Shirakaba\Queue\JobOutcome;
use Shirakaba\Queue\Jobs;
use Shirakaba\Queue\QueueOperation;
use Shirakaba\Queue\ReservedJob;
use Shirakaba\Queue\RetryPolicy;
use Throwable;

/** One reservation, including decoding and the operation after scope cleanup. */
final class JobAttempt
{
    public private(set) JobOutcome $outcome = JobOutcome::Lost;
    private ?string $invalid = null;
    private ?Throwable $decodingError = null;

    public function __construct(private readonly Jobs $jobs, private readonly ReservedJob $job, private readonly RetryPolicy $retries) {}

    public function handle(RequestScope $scope): void
    {
        $scope->record(new QueueOperation('reserve', $this->job->queue, true));
        $class = $this->jobs->classOf($this->job->type);
        $handler = $class === null ? null : $this->jobs->handlerOf($class);
        if ($class === null || $handler === null) {
            $this->invalid = sprintf('Unknown job type "%s".', $this->job->type);
            throw new JobFailed('Unregistered job type.');
        }
        try {
            $payload = JsonMapper::decode($this->job->payload, $class);
        } catch (Throwable $error) {
            $this->invalid = 'Undecodable payload: ' . $error->getMessage();
            $this->decodingError = $error;
            throw new JobFailed('Undecodable job payload.');
        }
        $handler($payload, $scope);
    }

    public function finish(?Throwable $error): QueueOperation
    {
        $queue = $this->jobs->queue;
        $job = $this->job;
        if ($error === null) {
            $accepted = $queue->acknowledge($job);
            $this->outcome = $accepted ? JobOutcome::Succeeded : JobOutcome::Lost;

            return new QueueOperation('acknowledge', $job->queue, $accepted);
        }
        if ($job->attempt < $job->maxAttempts && !$error instanceof JobFailed) {
            $accepted = $queue->release($job, $this->retries->delayAfter($job->attempt));
            $this->outcome = $accepted ? JobOutcome::Retried : JobOutcome::Lost;

            return new QueueOperation('release', $job->queue, $accepted);
        }
        $accepted = $queue->fail($job, $this->invalid ?? sprintf('%s: %s', $error::class, $error->getMessage()));
        $this->outcome = $accepted ? JobOutcome::Failed : JobOutcome::Lost;

        return new QueueOperation('fail', $job->queue, $accepted);
    }

    public function status(): int
    {
        return match ($this->outcome) {
            JobOutcome::Succeeded => 200,
            JobOutcome::Retried => 503,
            JobOutcome::Lost, JobOutcome::Failed => 500,
        };
    }

    /** Preserve the original decoding error, or null for an unregistered type. */
    public function cause(?Throwable $error): ?Throwable
    {
        return $this->invalid === null ? $error : $this->decodingError;
    }
}
