<?php

declare(strict_types=1);

namespace Shirakaba\Queue;

use Shirakaba\Core\Observe\Event;
use Shirakaba\Database\Observe\DatabaseEvent;

/** No payload, reservation token or error message travels with an operation. */
final readonly class QueueOperation implements Event, DatabaseEvent
{
    /** @param 'push'|'reserve'|'acknowledge'|'release'|'fail' $operation */
    public function __construct(public string $operation, public string $queue, public bool $accepted) {}

    public function name(): string
    {
        return 'queue.' . $this->operation;
    }

    public function duration(): ?float
    {
        return null;
    }

    /** @return array{'queue.name': string, 'queue.accepted': bool} */
    public function attributes(): array
    {
        return ['queue.name' => $this->queue, 'queue.accepted' => $this->accepted];
    }
}
