<?php

declare(strict_types=1);

namespace Kaly\Benchmarks;

/** @param list<float|int> $samples */
function median(array $samples): ?float
{
    if ($samples === []) {
        return null;
    }

    sort($samples);
    $count = count($samples);
    $middle = intdiv($count, 2);
    if (($count % 2) === 0) {
        return ($samples[$middle - 1] + $samples[$middle]) / 2;
    }
    return $samples[$middle];
}
