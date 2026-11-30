<?php

declare(strict_types=1);

namespace Kaly\Time;

use JsonSerializable;
use Stringable;

/**
 * A wall-clock time with no date or timezone, stored to nanosecond precision.
 *
 * The canonical form carries seconds and drops trailing fractional zeros.
 * Comparison follows the order of times within a civil day.
 */
final readonly class CivilTimeOfDay implements ParsableCivilTimeOfDayInterface, Stringable, JsonSerializable
{
    private const PATTERN = '/^((?:[01][0-9]|2[0-3]):[0-5][0-9])(?::([0-5][0-9])(?:\.([0-9]{1,9}))?)?$/D';

    private function __construct(
        private string $value,
    ) {}

    public static function parse(string $value): ?static
    {
        if (preg_match(self::PATTERN, $value, $parts) !== 1) {
            return null;
        }

        $seconds = $parts[2] ?? '00';
        $fraction = rtrim($parts[3] ?? '', '0');
        $canonical = $parts[1] . ':' . $seconds;
        if ($fraction !== '') {
            $canonical .= '.' . $fraction;
        }
        return new self($canonical);
    }

    public static function isValid(string $value): bool
    {
        return self::parse($value) !== null;
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public function jsonSerialize(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function isBefore(self $other): bool
    {
        return strcmp($this->value, $other->value) < 0;
    }

    public function isAfter(self $other): bool
    {
        return strcmp($this->value, $other->value) > 0;
    }
}
