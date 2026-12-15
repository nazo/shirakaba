<?php

declare(strict_types=1);

namespace Shirakaba\Time;

/** Elapsed time and interruptible worker pacing, independent of UTC adjustments. */
interface MonotonicClock
{
    public function nanoseconds(): int;

    /** @param positive-int $microseconds */
    public function sleep(int $microseconds): void;
}
