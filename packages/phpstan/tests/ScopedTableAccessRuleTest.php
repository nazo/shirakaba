<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Shirakaba\PHPStan\Internal\EntityTableCollector;
use Shirakaba\PHPStan\Internal\TableAccessCollector;
use Shirakaba\PHPStan\ScopedTableAccessRule;

/**
 * @extends RuleTestCase<ScopedTableAccessRule>
 */
final class ScopedTableAccessRuleTest extends RuleTestCase
{
    private const string TIP = 'See vendor/shirakaba/docs/fixes/shirakaba.scopedTable.md';

    /** @var list<string> */
    private array $unscopedPaths = [];

    protected function getRule(): Rule
    {
        return new ScopedTableAccessRule();
    }

    protected function getCollectors(): array
    {
        return [new EntityTableCollector(), new TableAccessCollector($this->unscopedPaths)];
    }

    public function testReportsSqlAndQueryBuilderCallsOnScopedTables(): void
    {
        $boards = self::message('SQL text', 'boards', 'Board');
        $this->analyse($this->files(), [
            [$boards, 14, self::TIP],
            [self::message('SQL text', 'cards', 'Card'), 15, self::TIP],
            [$boards, 17, self::TIP],
            [self::message('The query builder', 'boards', 'Board'), 18, self::TIP],
            [self::message('The query builder', 'cards', 'Card'), 20, self::TIP],
            [self::message('The query builder', 'cards', 'Card'), 21, self::TIP],
            [$boards, 23, self::TIP],
        ]);
    }

    public function testAllowsUnscopedPaths(): void
    {
        $this->unscopedPaths = ['#/data/scopes/tables\.php$#'];

        $this->analyse($this->files(), []);
    }

    public function testTablesInSql(): void
    {
        self::assertSame(
            ['a', 'b', 'c', 'd'],
            TableAccessCollector::tablesIn('SELECT * FROM a JOIN `b` ON 1 WHERE x IN (SELECT y FROM s.c); INSERT INTO [d] VALUES (1)'),
        );
        self::assertSame([], TableAccessCollector::tablesIn('SELECT 1'));
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        return [__DIR__ . '/data/scopes/tables.php', __DIR__ . '/data/scopes/Board.php', __DIR__ . '/data/scopes/Card.php'];
    }

    private static function message(string $kind, string $table, string $entity): string
    {
        return sprintf(
            '%s reaches the table %s of Shirakaba\PHPStan\Tests\Scopes\%s, which requires the scope Shirakaba\PHPStan\Tests\Scopes\InOrganization (#[RequiredScope]) that only the ORM applies; query it with Entities::query(%s::class)->scoped(...), or allow this path in shirakaba.unscopedPaths.',
            $kind,
            $table,
            $entity,
            $entity,
        );
    }
}
