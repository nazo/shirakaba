<?php

declare(strict_types=1);

namespace Shirakaba\Conformance\Tests\Faults;

use Override;
use PDO;
use PDOException;
use PDOStatement;

/**
 * A PDO whose operations Faults counts and fails.
 */
final class FaultyPdo extends PDO
{
    public function __construct(
        string $dsn,
        private readonly Faults $faults,
    ) {
        parent::__construct($dsn);
        $this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [FaultyStatement::class]);
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $statement = parent::prepare($query, $options);
        if ($statement instanceof FaultyStatement) {
            $statement->faults = $this->faults;
        }

        return $statement;
    }

    #[Override]
    public function exec(string $statement): int|false
    {
        $this->faults->check('exec');

        return parent::exec($statement);
    }

    #[Override]
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $this->faults->check('query');

        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }

    #[Override]
    public function beginTransaction(): bool
    {
        $this->faults->check('begin');

        return parent::beginTransaction();
    }

    #[Override]
    public function commit(): bool
    {
        try {
            $this->faults->check('commit');
        } catch (PDOException $failure) {
            // The server rolls a transaction back when its commit fails.
            if (parent::inTransaction()) {
                parent::rollBack();
            }

            throw $failure;
        }

        return parent::commit();
    }

    #[Override]
    public function rollBack(): bool
    {
        try {
            $this->faults->check('rollback');
        } catch (PDOException $failure) {
            // A connection that cannot roll back has lost the transaction with it.
            if (parent::inTransaction()) {
                parent::rollBack();
            }

            throw $failure;
        }

        return parent::rollBack();
    }
}
