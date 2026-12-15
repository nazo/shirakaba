<?php

declare(strict_types=1);

namespace Shirakaba\Conformance\Tests;

use Shirakaba\Json\JsonDto;

/**
 * The job of ScheduleModelTest: one task's run for one minute slot.
 */
#[JsonDto]
final readonly class ScheduledTask
{
    public function __construct(
        public string $task,
        public int $minute,
    ) {}
}
