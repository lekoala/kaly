<?php

declare(strict_types=1);

namespace Kaly\Tests\Mocks;

use Kaly\Time\CivilDateTime;
use Kaly\Time\ParsableCivilDateTimeInterface;
use Stringable;

/**
 * An application adapter used to test mapping through the civil contract.
 */
final readonly class TestCivilDateTime implements ParsableCivilDateTimeInterface, Stringable
{
    private function __construct(
        private string $value,
    ) {}

    public static function parse(string $value): ?static
    {
        $dateTime = CivilDateTime::parse($value);

        return $dateTime === null ? null : new self($dateTime->toString());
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
