<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Util\Lists;

/**
 * Mago analysis fixture: the parameter type only accepts a non-empty string,
 * so analysis fails if the Lists helpers ever widen their element types.
 *
 * @param non-empty-string $value
 */
function requireListsNonEmptyString(string $value): void {}

/**
 * @param array<array-key,string> $values
 */
function assertListsMagoTypeInference(array $values): void
{
    foreach (Lists::nonEmptyStrings($values) as $value) {
        requireListsNonEmptyString($value);
    }
    foreach (Lists::split('fr,en') as $value) {
        requireListsNonEmptyString($value);
    }
    foreach (Lists::split('/a/ /b', '/', trim: false) as $value) {
        requireListsNonEmptyString($value);
    }
}
