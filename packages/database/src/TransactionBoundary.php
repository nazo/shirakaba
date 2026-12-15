<?php

declare(strict_types=1);

namespace Shirakaba\Database;

use Shirakaba\Database\Observe\DatabaseEvent;

final readonly class TransactionBoundary implements DatabaseEvent
{
    /** @param 'begin'|'commit'|'rollback' $operation */
    public function __construct(public string $operation, public int $depth) {}

    public function name(): string
    {
        return 'db.transaction.' . $this->operation;
    }

    public function duration(): ?float
    {
        return null;
    }

    /** @return array{'db.transaction.depth': int} */
    public function attributes(): array
    {
        return ['db.transaction.depth' => $this->depth];
    }
}
