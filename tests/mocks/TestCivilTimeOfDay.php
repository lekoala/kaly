<?php

declare(strict_types=1);

namespace Kaly\Tests\Mocks;

use Kaly\Time\CivilTimeOfDay;
use Kaly\Time\ParsableCivilTimeOfDayInterface;
use Stringable;

/**
 * An application adapter used to test mapping through the civil contract.
 */
final readonly class TestCivilTimeOfDay implements ParsableCivilTimeOfDayInterface, Stringable
{
    private function __construct(
        private string $value,
    ) {}

    public static function parse(string $value): ?static
    {
        $time = CivilTimeOfDay::parse($value);

        return $time === null ? null : new self($time->toString());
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
