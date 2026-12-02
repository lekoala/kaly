<?php

declare(strict_types=1);

namespace Kaly\Tests\TypeInference\Mago;

use Kaly\Util\Lists;

/**
 * Mago analysis fixture: the parameter type requires the documented result
 * type, so analysis fails if the Lists helpers widen it.
 *
 * @param list<non-empty-string> $values
 */
function requireListsNonEmptyStringList(array $values): void {}

/**
 * @param array<array-key,string> $values
 */
function assertListsMagoTypeInference(array $values): void
{
    requireListsNonEmptyStringList(Lists::nonEmptyStrings($values));
    requireListsNonEmptyStringList(Lists::split('fr,en'));
    requireListsNonEmptyStringList(Lists::split('/a/ /b', '/', trim: false));
}
