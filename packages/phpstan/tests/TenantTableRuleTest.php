<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Shirakaba\PHPStan\Internal\CallCollector;
use Shirakaba\PHPStan\Internal\EntityTableCollector;
use Shirakaba\PHPStan\Internal\FunctionCollector;
use Shirakaba\PHPStan\Internal\TableAccessCollector;
use Shirakaba\PHPStan\Internal\TenantConditionCollector;
use Shirakaba\PHPStan\Internal\TenantTableCollector;
use Shirakaba\PHPStan\TenantTableRule;

/**
 * @extends RuleTestCase<TenantTableRule>
 */
final class TenantTableRuleTest extends RuleTestCase
{
    private const string TIP = 'See vendor/shirakaba/docs/fixes/shirakaba.tenantTable.md';
    private const array COLUMNS = ['organisation_id'];

    /** @var list<string> */
    private array $unscopedPaths = [];

    /** @var list<string> */
    private array $tenantColumns = self::COLUMNS;

    protected function getRule(): Rule
    {
        return new TenantTableRule();
    }

    protected function getCollectors(): array
    {
        return [
            new EntityTableCollector(),
            new TableAccessCollector($this->unscopedPaths),
            new TenantTableCollector($this->tenantColumns),
            new TenantConditionCollector(),
            new FunctionCollector(),
            new CallCollector(self::createReflectionProvider()),
        ];
    }

    public function testReportsTenantTablesReachedWithoutTheirColumn(): void
    {
        $this->analyse($this->files(), [
            [self::sql('projects'), 15, self::TIP],
            [self::sql('notes'), 19, self::TIP],
            [self::sql('notes'), 21, self::TIP],
            [self::builder('projects'), 23, self::TIP],
            [self::builder('notes'), 25, self::TIP],
            [self::builder('projects'), 28, self::TIP],
            [
                'Shirakaba\PHPStan\Tests\Tenants\Label maps the tenant table labels (column organisation_id) without #[RequiredScope], so its queries are not limited to a tenant; add #[RequiredScope] with a scope on that column.',
                10,
                self::TIP,
            ],
            [self::child('SQL text', 'cards', 'cards.project_id → projects'), 28, self::TIP],
            [self::child('SQL text', 'cards', 'cards.project_id → projects'), 36, self::TIP],
            [self::child('The query builder', 'comments', 'comments.card_id → cards'), 57, self::TIP],
            [self::child('SQL text', 'cards', 'cards.project_id → projects'), 64, self::TIP],
        ]);
    }

    public function testAllowsUnscopedPaths(): void
    {
        $this->unscopedPaths = ['#/data/tenants/(queries|Cards)\.php$#'];

        $this->analyse($this->files(), [[
            'Shirakaba\PHPStan\Tests\Tenants\Label maps the tenant table labels (column organisation_id) without #[RequiredScope], so its queries are not limited to a tenant; add #[RequiredScope] with a scope on that column.',
            10,
            self::TIP,
        ]]);
    }

    public function testIsOffWithoutTenantColumns(): void
    {
        $this->tenantColumns = [];

        $this->analyse($this->files(), []);
    }

    public function testComparesColumns(): void
    {
        self::assertTrue(TableAccessCollector::compares('SELECT 1 FROM t WHERE `t`.`organisation_id`= ?', self::COLUMNS));
        self::assertTrue(TableAccessCollector::compares('SELECT 1 FROM t JOIN o ON o.id = t.organisation_id', self::COLUMNS));
        self::assertTrue(TableAccessCollector::compares('DELETE FROM t WHERE organisation_id IN (?)', self::COLUMNS));
        self::assertFalse(TableAccessCollector::compares('SELECT organisation_id FROM t', self::COLUMNS));
        self::assertFalse(TableAccessCollector::compares('SELECT 1 FROM t WHERE parent_organisation_id = ?', self::COLUMNS));
        self::assertSame([], TableAccessCollector::filteredTablesIn('CREATE TABLE t AS SELECT * FROM u'));
        self::assertSame(['u'], TableAccessCollector::filteredTablesIn('INSERT INTO t SELECT * FROM u'));
    }

    public function testDefinedIn(): void
    {
        $collector = new TenantTableCollector(self::COLUMNS);

        self::assertSame(['t', ['organisation_id'], []], $collector->definedIn('create table "t" ("organisation_id" integer, n numeric(10, 2))'));
        self::assertSame(
            ['c', [], [['p', 'projects'], ['u', 'users']]],
            $collector->definedIn('CREATE TABLE c (id INTEGER, p INTEGER REFERENCES "projects" (id), u INTEGER, FOREIGN KEY (u) REFERENCES users)'),
        );
        self::assertSame(['c', [], [['p', 'projects']]], $collector->definedIn('ALTER TABLE c ADD COLUMN p INTEGER REFERENCES projects(id)'));
        self::assertNull($collector->definedIn('CREATE TABLE t (id INTEGER, CONSTRAINT c CHECK (organisation_id > 0))'));
        self::assertNull($collector->definedIn('SELECT organisation_id FROM t'));
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        return [
            __DIR__ . '/data/tenants/schema.php',
            __DIR__ . '/data/tenants/queries.php',
            __DIR__ . '/data/tenants/Label.php',
            __DIR__ . '/data/tenants/Board.php',
            __DIR__ . '/data/tenants/Cards.php',
        ];
    }

    private static function sql(string $table): string
    {
        return sprintf(
            'SQL text reaches the tenant table %s without comparing its tenant column organisation_id, so it can return or change rows of every tenant; add the condition, map the table to an entity with #[RequiredScope], or allow this path in shirakaba.unscopedPaths.',
            $table,
        );
    }

    private static function child(string $kind, string $table, string $through): string
    {
        return sprintf(
            '%s reaches the table %s, which belongs to a tenant through %s, without a tenant condition, so it can return or change rows of every tenant; compare a tenant column %s, filter on the foreign key in code that also reads the parent row with a tenant condition, or allow this path in shirakaba.unscopedPaths.',
            $kind,
            $table,
            $through,
            $kind === 'SQL text' ? 'in the same statement' : 'with where() in the same chain',
        );
    }

    private static function builder(string $table): string
    {
        return sprintf(
            'The query builder reaches the tenant table %s without where() on its tenant column organisation_id in the same chain, so it can return or change rows of every tenant; add the condition, map the table to an entity with #[RequiredScope], or allow this path in shirakaba.unscopedPaths.',
            $table,
        );
    }
}
