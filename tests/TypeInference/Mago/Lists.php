<?php

declare(strict_types=1);

namespace Kaly\Tests\TypeInference\Mago;

use Kaly\Util\Lists;

/**
 * Mago analysis fixture: the parameter type accepts exactly the documented
 * list shape, so analysis fails if the Lists helpers widen their result type.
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
