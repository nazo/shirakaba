<?php

declare(strict_types=1);

namespace Shirakaba\Conformance\Tests\Faults;

use PDO;
use PDOException;

/**
 * Counts the operations connections send to the database and makes one of them fail, for
 * FaultInjectionTest (docs/research/evals/phase-3-faults.md). An operation is a statement run,
 * BEGIN, COMMIT or ROLLBACK. "once" fails only the chosen operation, as a deadlock or a refused
 * statement would; "gone" fails it and every later one on every connection, as a lost database
 * would. A failed COMMIT rolls back first, as the server does.
 */
final class Faults
{
    public int $count = 0;
    public ?int $at = null;
    public bool $gone = false;

    /** @var list<string> the operations seen, for reading a scenario's sequence */
    public array $operations = [];

    public function inject(int $at, bool $gone): void
    {
        $this->count = 0;
        $this->operations = [];
        $this->at = $at;
        $this->gone = $gone;
    }

    public function off(): void
    {
        $this->at = null;
        $this->gone = false;
    }

    /**
     * @throws PDOException when this operation is to fail
     */
    public function check(string $operation): void
    {
        $this->count++;
        $this->operations[] = $operation;
        if ($this->at !== null && ($this->count === $this->at || $this->gone && $this->count > $this->at)) {
            throw new PDOException(sprintf('Injected failure of %s (operation %d).', $operation, $this->count));
        }
    }

    /**
     * A connection to a SQLite file whose operations this counts.
     */
    public function connect(string $file): PDO
    {
        return new FaultyPdo('sqlite:' . $file, $this);
    }
}
