<?php

declare(strict_types=1);

namespace Kaly\Tests\TypeInference\PhpStan;

use Kaly\Util\Arr;

/**
 * @param array<'item',int> $item
 * @param list<1|2> $values
 */
function assertArrTypeInference(string $label, array $item, array $values): void
{
    \PHPStan\Testing\assertType("array<'item', bool>", Arr::mapAssoc(
        static fn(string $key, int $value): bool => $key === 'item' && $value > 0,
        $item,
    ));
    \PHPStan\Testing\assertType('array<1|2, 1|2>', Arr::indexBy($values, static fn(int $value): int => $value));
    \PHPStan\Testing\assertType('array<int|string, list<1|2>>', Arr::groupBy($values, static fn(): string => $label));
}
