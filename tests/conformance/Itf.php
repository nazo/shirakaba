<?php

declare(strict_types=1);

namespace Shirakaba\Conformance\Tests;

use PHPUnit\Framework\Assert;

/**
 * Reads the Informal Trace Format that `quint run --mbt` writes, for the model replays
 * (docs/research/evals/phase-3-quint.md). Kept beside the tests rather than in a package until
 * something outside this repository replays models.
 */
final readonly class Itf
{
    /**
     * The states of a trace file, the initial one first.
     *
     * @return list<array<array-key, mixed>>
     */
    public static function states(string $file): array
    {
        $trace = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        Assert::assertIsArray($trace);
        Assert::assertIsArray($trace['states'] ?? null);

        return array_values(array_map(self::map(...), $trace['states']));
    }

    /**
     * An integer: {"#bigint": "12"}.
     */
    public static function int(mixed $value): int
    {
        $digits = is_array($value) ? $value['#bigint'] ?? null : $value;

        return is_string($digits) || is_int($digits) ? (int) $digits : 0;
    }

    /**
     * A list of integers.
     *
     * @return list<int>
     */
    public static function ints(mixed $list): array
    {
        return array_map(self::int(...), is_array($list) ? array_values($list) : []);
    }

    /**
     * A set of strings: {"#set": ["a", "b"]}, sorted.
     *
     * @return list<string>
     */
    public static function strings(mixed $set): array
    {
        $values = array_values(array_filter(self::map(self::map($set)['#set'] ?? null), is_string(...)));
        sort($values);

        return $values;
    }

    /**
     * The entries of a map: {"#map": [[key, value], ...]}.
     *
     * @return list<array{mixed, mixed}>
     */
    public static function entries(mixed $map): array
    {
        $entries = [];
        foreach (self::map(self::map($map)['#map'] ?? null) as $entry) {
            $pair = self::map($entry);
            $entries[] = [$pair[0] ?? null, $pair[1] ?? null];
        }

        return $entries;
    }

    /**
     * The value of a nondeterministic pick, an Option: {"tag": "Some", "value": ...}.
     *
     * @param array<array-key, mixed> $picks
     */
    public static function pick(array $picks, string $name): mixed
    {
        $option = self::map($picks[$name] ?? null);

        return ($option['tag'] ?? null) === 'Some' ? $option['value'] ?? null : null;
    }

    /**
     * A record, a tuple's {"#tup": [...]} or anything else as an array.
     *
     * @return array<array-key, mixed>
     */
    public static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }
}
