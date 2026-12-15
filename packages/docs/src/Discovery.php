<?php

declare(strict_types=1);

namespace Shirakaba\Docs;

use Shirakaba\Console\Argument;
use Shirakaba\Console\ConsoleBuilder;
use Shirakaba\Console\Output;
use Shirakaba\Console\UsageError;

final readonly class Discovery
{
    public static function register(ConsoleBuilder $cli, string $prefix = ''): void
    {
        $cli->command(
            $prefix . 'explain',
            static function (Output $output, #[Argument] string $code): void {
                if (preg_match('/^[a-zA-Z][a-zA-Z0-9.-]*$/D', $code) === 1) {
                    foreach (['messages', 'fixes', 'problems'] as $directory) {
                        $file = dirname(__DIR__) . '/' . $directory . '/' . $code . '.md';
                        if (is_file($file)) {
                            $output->write((string) file_get_contents($file));
                            return;
                        }
                    }
                }
                throw new UsageError('Unknown diagnostic code.');
            },
            'Show the cause and repair options for a diagnostic.',
        );

        $cli->command(
            $prefix . 'api',
            static function (Output $output, #[Argument] string $action, #[Argument] string $query): void {
                if (!in_array($action, ['search', 'describe', 'example'], true) || trim($query) === '') {
                    throw new UsageError('Use api search, api describe or api example followed by a symbol.');
                }
                /** @var array<string, array{summary:string,path:string,signatures:list<string>}> $catalogue */
                $catalogue = json_decode((string) file_get_contents(dirname(__DIR__) . '/api.json'), true, flags: JSON_THROW_ON_ERROR);
                $matches = [];
                $parts = explode('::', ltrim($query, '\\'), 2);
                foreach ($catalogue as $name => $entry) {
                    $short = substr($name, (int) strrpos($name, '\\') + 1);
                    $signatures = $entry['signatures'];
                    if (isset($parts[1])) {
                        $signatures = array_values(array_filter($signatures, static fn (string $signature): bool => str_starts_with(
                            strtolower(str_replace('static ', '', $signature)),
                            strtolower($parts[1]) . '(',
                        )));
                        if ($signatures === []) {
                            continue;
                        }
                    }
                    $target = $parts[0];
                    if (
                        $action === 'search'
                            ? stripos($name . ' ' . $entry['summary'] . ' ' . implode(' ', $signatures), $target) === false
                            : strcasecmp($short, $target) !== 0
                                && strcasecmp($name, $target) !== 0
                    ) {
                        continue;
                    }
                    $matches[$name] = [$short, $entry, $signatures];
                }
                if ($matches === []) {
                    throw new UsageError('No matching public API.');
                }
                if ($action === 'search') {
                    foreach ($matches as $name => [, $entry]) {
                        $output->line($name . ' ' . $entry['summary']);
                    }
                    return;
                }
                if (count($matches) !== 1) {
                    throw new UsageError('Use a qualified name: ' . implode(', ', array_keys($matches)));
                }
                $name = array_key_first($matches);
                [$short, $entry, $signatures] = $matches[$name];
                if ($action === 'example') {
                    foreach (['endpoint', 'query'] as $example) {
                        $source = (string) file_get_contents(dirname(__DIR__) . '/examples/' . $example . '.php');
                        if (str_contains($source, 'use ' . $name . ';') && (!isset($parts[1]) || str_contains($source, $parts[1] . '('))) {
                            $output->write($source);
                            return;
                        }
                    }
                    throw new UsageError('No checked example for ' . $short . '. Use api describe for its signature.');
                }
                $output->line($name . ' (vendor/shirakaba/' . $entry['path'] . ')');
                $output->line($entry['summary']);
                foreach ($signatures as $signature) {
                    $output->line($signature);
                }
            },
            'Search, describe or show checked examples from the installed API index.',
        );
    }
}
