<?php

declare(strict_types=1);

namespace Kaly\Tests\Mocks;

use Kaly\Time\ParsableCivilTimeOfDayInterface;
use Stringable;

/**
 * A contract implementation used to test the mapper's time branch, since Kaly
 * ships no native `CivilTimeOfDay`.
 */
final readonly class TestCivilTimeOfDay implements ParsableCivilTimeOfDayInterface, Stringable
{
    private function __construct(
        private string $value,
    ) {}

    public static function parse(string $value): ?static
    {
        $pattern = '/^([0-9]{2}):([0-9]{2})(?::([0-9]{2})(?:\.([0-9]{0,8}[1-9]))?)?$/D';
        if (preg_match($pattern, $value, $matches) !== 1) {
            return null;
        }

        $hours = (int) $matches[1];
        $minutes = (int) $matches[2];
        $seconds = isset($matches[3]) ? (int) $matches[3] : 0;
        if ($hours > 23 || $minutes > 59 || $seconds > 59) {
            return null;
        }

        $fraction = $matches[4] ?? '';

        return new self(sprintf('%02d:%02d:%02d%s', $hours, $minutes, $seconds, $fraction === '' ? '' : '.' . $fraction));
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
