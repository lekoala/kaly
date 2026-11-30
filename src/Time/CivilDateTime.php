<?php

declare(strict_types=1);

namespace Kaly\Time;

use JsonSerializable;
use Stringable;

/**
 * A calendar date and wall-clock time without a timezone.
 *
 * A literal T joins the canonical forms of CivilDate and CivilTimeOfDay.
 * Parsing and comparison work on the calendar date and clock reading.
 */
final readonly class CivilDateTime implements ParsableCivilDateTimeInterface, Stringable, JsonSerializable
{
    private function __construct(
        private string $value,
    ) {}

    public static function parse(string $value): ?static
    {
        $parts = explode('T', $value, 2);
        if (!isset($parts[1])) {
            return null;
        }

        $date = CivilDate::parse($parts[0]);
        $time = CivilTimeOfDay::parse($parts[1]);
        if ($date === null || $time === null) {
            return null;
        }

        return new self($date->toString() . 'T' . $time->toString());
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
