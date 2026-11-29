<?php

declare(strict_types=1);

namespace Kaly\Tests\Mocks;

use Kaly\Time\ParsableCivilDateInterface;
use Kaly\Time\ParsableCivilTimeOfDayInterface;

final readonly class AmbiguousCivil implements ParsableCivilDateInterface, ParsableCivilTimeOfDayInterface
{
    public static function parse(string $value): ?static
    {
        return null;
    }

    public function toString(): string
    {
        return '';
    }
}
