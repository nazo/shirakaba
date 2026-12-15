<?php

declare(strict_types=1);

namespace Shirakaba\PHPStan\Tests;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Shirakaba\PHPStan\EntityTableCollector;
use Shirakaba\PHPStan\TableAccessCollector;
use Shirakaba\PHPStan\TenantConditionCollector;
use Shirakaba\PHPStan\TenantTableCollector;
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
            new TableAccessCollector($this->unscopedPaths, $this->tenantColumns),
            new TenantTableCollector($this->tenantColumns),
            new TenantConditionCollector($this->tenantColumns),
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
        ]);
    }

    public function testAllowsUnscopedPaths(): void
    {
        $this->unscopedPaths = ['#/data/tenants/queries\.php$#'];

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

        self::assertSame(['t', ['organisation_id']], $collector->definedIn('create table "t" ("organisation_id" integer, n numeric(10, 2))'));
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
        ];
    }

    private static function sql(string $table): string
    {
        return sprintf(
            'SQL text reaches the tenant table %s without comparing its tenant column organisation_id, so it can return or change rows of every tenant; add the condition, map the table to an entity with #[RequiredScope], or allow this path in shirakaba.unscopedPaths.',
            $table,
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
