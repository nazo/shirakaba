<?php

declare(strict_types=1);

namespace Shirakaba\Time;

use Psr\Clock\ClockInterface;
use Random\Randomizer;

/** Time-ordered identifiers with independent random suffixes within a millisecond. */
final readonly class Ids
{
    public function __construct(private ClockInterface $clock = new SystemClock(), private Randomizer $random = new Randomizer()) {}

    public function uuidV7(): string
    {
        $bytes = $this->bytes();
        $bytes[6] = chr((ord($bytes[6]) & 15) | 0x70);
        $bytes[8] = chr((ord($bytes[8]) & 63) | 0x80);
        $hex = bin2hex($bytes);

        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
    }

    public function ulid(): string
    {
        $alphabet = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';
        $bits = '00';
        foreach (str_split($this->bytes()) as $byte) {
            $bits .= sprintf('%08b', ord($byte));
        }

        return implode('', array_map(static fn (string $chunk): string => $alphabet[(int) bindec($chunk)], str_split($bits, 5)));
    }

    private function bytes(): string
    {
        $now = $this->clock->now();
        $milliseconds = ($now->getTimestamp() * 1000) + (int) $now->format('v');
        if ($milliseconds < 0 || $milliseconds > 0xffffffffffff) {
            throw new \OutOfRangeException('The timestamp must fit in 48 unsigned bits.');
        }

        return substr(pack('J', $milliseconds), 2) . $this->random->getBytes(10);
    }
}
