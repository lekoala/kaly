<?php

declare(strict_types=1);

namespace Kaly\Tests\Mocks;

use Kaly\Time\CivilDate;
use Kaly\Time\ParsableCivilDateTimeInterface;
use Stringable;

/**
 * A contract implementation used to test the mapper's date-time branch, since
 * Kaly ships no native `CivilDateTime`.
 */
final readonly class TestCivilDateTime implements ParsableCivilDateTimeInterface, Stringable
{
    private function __construct(
        private string $value,
    ) {}

    public static function parse(string $value): ?static
    {
        if (preg_match('/^([0-9]{4}-[0-9]{2}-[0-9]{2})T(.+)$/D', $value, $matches) !== 1) {
            return null;
        }

        $date = CivilDate::parse($matches[1]);
        $time = TestCivilTimeOfDay::parse($matches[2]);
        if ($date === null || $time === null) {
            return null;
        }

        return new self($date->toString() . 'T' . $time->toString());
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
