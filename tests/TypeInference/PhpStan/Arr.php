<?php

declare(strict_types=1);

namespace Kaly\Tests\TypeInference\PhpStan;

use Kaly\Util\Arr;

function assertArrTypeInference(string $label): void
{
    \PHPStan\Testing\assertType("array<'item', bool>", Arr::mapAssoc(
        static fn(string $key, int $value): bool => $key === 'item' && $value > 0,
        ['item' => 1],
    ));
    \PHPStan\Testing\assertType('array<int, 1|2>', Arr::indexBy([1, 2], static fn(int $value): int => $value));
    \PHPStan\Testing\assertType('array<int|string, list<1|2>>', Arr::groupBy([1, 2], static fn(): string => $label));
}
