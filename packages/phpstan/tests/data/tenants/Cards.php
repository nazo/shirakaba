<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests\Tenants;

use Closure;
use Shirakaba\Database\Reader;
use Shirakaba\Query\Select;

final readonly class Cards
{
    public function __construct(
        private Reader $reader,
    ) {}

    /** @return list<array<string, mixed>> */
    public function checked(int $organisation, int $project): array
    {
        $this->requireProject($organisation, $project);

        return $this->reader->fetchAll('SELECT title FROM cards WHERE project_id = ?', [$project]);
    }

    /** @return list<array<string, mixed>> */
    public function unchecked(int $project): array
    {
        return $this->reader->fetchAll('SELECT title FROM cards WHERE project_id = ?', [$project]);
    }

    /** @return array<string, mixed>|null */
    public function byKey(int $organisation, int $project, int $card): ?array
    {
        $this->requireProject($organisation, $project);

        return $this->reader->fetchOne('SELECT title FROM cards WHERE id = ?', [$card]);
    }

    /** @return array<string, mixed>|null */
    public function joined(int $organisation, int $card): ?array
    {
        return $this->reader->fetchOne('SELECT c.title FROM cards c JOIN projects p ON p.id = c.project_id WHERE c.id = ? AND p.organisation_id = ?', [$card, $organisation]);
    }

    /** @return list<array<string, mixed>> */
    public function comments(int $organisation, int $project, int $card): array
    {
        $this->requireProject($organisation, $project);
        $this->reader->fetchOne('SELECT id FROM cards WHERE id = ? AND project_id = ?', [$card, $project]);

        return Select::from('comments')->where('card_id', '=', $card)->fetchAll($this->reader);
    }

    /** @return list<array<string, mixed>> */
    public function commentsUnchecked(int $card): array
    {
        return Select::from('comments')->where('card_id', '=', $card)->fetchAll($this->reader);
    }

    public function later(int $organisation, int $project): Closure
    {
        $this->requireProject($organisation, $project);

        return fn (): array => $this->reader->fetchAll('SELECT title FROM cards WHERE project_id = ?', [$project]);
    }

    private function requireProject(int $organisation, int $project): void
    {
        $this->reader->fetchOne('SELECT id FROM projects WHERE id = ? AND organisation_id = ?', [$project, $organisation]);
    }
}

/** @return list<array<string, mixed>> */
function cardsOf(Reader $reader, int $organisation, int $project): array
{
    projectOf($reader, $organisation, $project);

    return $reader->fetchAll('SELECT title FROM cards WHERE project_id = ?', [$project]);
}

/** @return array<string, mixed>|null */
function projectOf(Reader $reader, int $organisation, int $project): ?array
{
    return $reader->fetchOne('SELECT id FROM projects WHERE id = ? AND organisation_id = ?', [$project, $organisation]);
}

function tags(Reader $reader): void
{
    $reader->fetchAll('SELECT * FROM tags');
}
