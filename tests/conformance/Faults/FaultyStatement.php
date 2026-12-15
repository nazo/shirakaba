<?php

declare(strict_types=1);

namespace Shirakaba\Conformance\Tests\Faults;

use Override;
use PDOStatement;

/**
 * A prepared statement whose runs Faults counts and fails. PDO creates it through
 * PDO::ATTR_STATEMENT_CLASS, and FaultyPdo::prepare() hands it the Faults.
 */
final class FaultyStatement extends PDOStatement
{
    public ?Faults $faults = null;

    /**
     * @param array<array-key, mixed>|null $params
     */
    #[Override]
    public function execute(?array $params = null): bool
    {
        $this->faults?->check('execute');

        return parent::execute($params);
    }
}
