<?php

declare(strict_types=1);

namespace Kaly\Tests\Mocks;

use Kaly\Time\ParsableCivilDateInterface;

abstract class AbstractCivilDate implements ParsableCivilDateInterface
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
