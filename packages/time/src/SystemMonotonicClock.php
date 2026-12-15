<?php

declare(strict_types=1);

namespace Shirakaba\Time;

final readonly class SystemMonotonicClock implements MonotonicClock
{
    /** @phpstan-impure nondeterministic.time */
    public function nanoseconds(): int
    {
        return (int) hrtime(true);
    }

    public function sleep(int $microseconds): void
    {
        usleep($microseconds);
    }
}
