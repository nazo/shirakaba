<?php

declare(strict_types=1);

namespace Shirakaba\Orm;

use Shirakaba\Database\Error\DatabaseError;
use Shirakaba\Database\Reader;
use Shirakaba\Orm\Mapping\EntityMap;
use Shirakaba\Orm\Mapping\Field;

/**
 * Compares entity mappings with the live schema, for a CI step after migrations:
 *
 *     $problems = SchemaCheck::entities([Task::class, User::class], $reader);
 *     // ['Task: table "tasks" has no column "due_on"', ...]
 *
 * It reports missing tables and columns, non-nullable properties over nullable columns, which
 * would fail when a NULL is read, and columns whose type cannot hold the property's: a string
 * property over an INTEGER column, an int over text (design/08-database.md). Types are compared by
 * family, so an int over BIGINT or a date over SQLite's text is fine, and fields with a custom
 * column type are left alone. SQLite stores any value in any column, so only this check sees
 * such a mismatch there.
 */
final readonly class SchemaCheck
{
    /**
     * @param list<class-string> $classes
     * @return list<string> problems; empty when the mappings match
     * @throws DatabaseError
     */
    public static function entities(array $classes, Reader $db): array
    {
        $problems = [];
        foreach ($classes as $class) {
            $map = EntityMap::of($class);
            $short = substr((string) strrchr('\\' . $class, '\\'), 1);
            $columns = self::details($map->table, $db);
            if ($columns === []) {
                $problems[] = sprintf('%s: table "%s" does not exist.', $short, $map->table);
                continue;
            }
            $dialect = $db->dialect()->name();
            foreach (self::fields($map->fields) as $field) {
                $column = $columns[$field->column] ?? null;
                if ($column === null) {
                    $problems[] = sprintf('%s: table "%s" has no column "%s" for $%s.', $short, $map->table, $field->column, $field->property);
                    continue;
                }
                if ($column['nullable'] && !$field->nullable && !$field->generated) {
                    $problems[] = sprintf('%s: column "%s" allows NULL, but $%s is not nullable.', $short, $field->column, $field->property);
                }
                $family = self::family($dialect, $column['type']);
                $accepted = self::accepted($field);
                if ($family !== null && $accepted !== null && !in_array($family, $accepted, true)) {
                    $problems[] = sprintf(
                        '%s: column "%s" is %s, which cannot hold $%s (%s).',
                        $short,
                        $field->column,
                        strtoupper($column['type']),
                        $field->property,
                        self::describe($field),
                    );
                }
            }
        }

        return $problems;
    }

    /**
     * @param list<Field> $fields
     * @return list<Field> stored fields, with embedded ones flattened
     */
    private static function fields(array $fields): array
    {
        $flat = [];
        foreach ($fields as $field) {
            if ($field->kind === 'embedded') {
                foreach (self::fields($field->children) as $child) {
                    // A nullable embedded value makes all its columns nullable.
                    $flat[] = $field->nullable
                        ? new Field($child->property, $child->column, $child->kind, $child->type, true, $child->hasDefault, $child->default)
                        : $child;
                }
                continue;
            }
            $flat[] = $field;
        }

        return $flat;
    }

    /**
     * The live columns of a table; empty when it does not exist.
     *
     * @return array<string, bool> column => nullable
     * @internal
     */
    public static function columns(string $table, Reader $db): array
    {
        return array_map(static fn (array $column): bool => $column['nullable'], self::details($table, $db));
    }

    /**
     * The column families a field's values fit in, or null when it is not compared.
     *
     * @return list<string>|null
     */
    private static function accepted(Field $field): ?array
    {
        $type = match ($field->kind) {
            'value' => $field->type,
            'wrapper' => $field->innerType,
            'json' => 'json',
            default => null,
        };
        $date = ['datetime', 'text', 'numeric', 'integer'];

        return match (true) {
            $type === 'int' => ['integer', 'numeric'],
            $type === 'float' => ['float', 'numeric'],
            $type === 'string' => ['text'],
            $type === 'bool' => ['bool', 'integer', 'numeric'],
            $type === 'json' => ['json', 'text'],
            $type === null => null,
            is_a($type, \DateTimeInterface::class, true), is_a($type, \Shirakaba\Time\LocalDate::class, true) => $date,
            is_a($type, \BackedEnum::class, true) => new \ReflectionEnum($type)->getBackingType()?->getName() === 'int' ? ['integer', 'numeric'] : ['text'],
            default => null,
        };
    }

    private static function describe(Field $field): string
    {
        return match ($field->kind) {
            'wrapper' => sprintf('%s of %s', $field->type, $field->innerType ?? 'mixed'),
            'json' => 'JSON',
            default => $field->type,
        };
    }

    /**
     * The family of a column type: integer, float, numeric, text, bool, datetime, json or binary;
     * null when unknown. SQLite types are read by its affinity rules.
     */
    private static function family(string $dialect, string $type): ?string
    {
        $type = strtolower($type);
        if ($dialect === 'sqlite') {
            return match (true) {
                str_contains($type, 'int') => 'integer',
                str_contains($type, 'char'), str_contains($type, 'clob'), str_contains($type, 'text') => 'text',
                $type === '' || str_contains($type, 'blob') => null,
                str_contains($type, 'real'), str_contains($type, 'floa'), str_contains($type, 'doub') => 'float',
                default => 'numeric',
            };
        }

        return match (true) {
            $type === 'boolean', $type === 'bool' => 'bool',
            $type === 'tinyint' => 'integer',
            str_contains($type, 'int'), str_contains($type, 'serial') => 'integer',
            in_array($type, ['real', 'double', 'double precision', 'float'], true) => 'float',
            in_array($type, ['numeric', 'decimal'], true) => 'numeric',
            str_contains($type, 'char'), str_contains($type, 'text'), in_array($type, ['enum', 'set', 'uuid', 'citext'], true) => 'text',
            str_contains($type, 'time'), $type === 'date' => 'datetime',
            str_starts_with($type, 'json') => 'json',
            str_contains($type, 'blob'), $type === 'bytea', str_contains($type, 'binary') => 'binary',
            default => null,
        };
    }

    /**
     * @return array<string, array{nullable: bool, type: string}>
     */
    private static function details(string $table, Reader $db): array
    {
        $rows = match ($db->dialect()->name()) {
            'sqlite' => array_map(
                static fn (array $row): array => [
                    'name' => $row['name'] ?? null,
                    'type' => $row['type'] ?? '',
                    'nullable' =>
                        (int) (is_numeric($row['notnull'] ?? null) ? $row['notnull'] : 0) === 0
                            && (int) (is_numeric($row['pk'] ?? null) ? $row['pk'] : 0) === 0,
                ],
                $db->fetchAll(new \Shirakaba\Database\Internal\GeneratedSql(sprintf('PRAGMA table_info(%s)', $db->dialect()->quoteIdentifier($table)))),
            ),
            'mysql' => $db->fetchAll(
                "SELECT column_name AS name, data_type AS type, is_nullable = 'YES' AS nullable FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?",
                [
                    $table,
                ],
            ),
            default => $db->fetchAll(
                "SELECT column_name AS name, data_type AS type, is_nullable = 'YES' AS nullable FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ?",
                [
                    $table,
                ],
            ),
        };
        $columns = [];
        foreach ($rows as $row) {
            $name = $row['name'] ?? null;
            if (is_string($name)) {
                $nullable = $row['nullable'] ?? false;
                $type = $row['type'] ?? '';
                $columns[$name] = [
                    'nullable' => $nullable === true || $nullable === 1 || $nullable === '1' || $nullable === 't',
                    'type' => is_string($type) ? $type : '',
                ];
            }
        }

        return $columns;
    }
}
