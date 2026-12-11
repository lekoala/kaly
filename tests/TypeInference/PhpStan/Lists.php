<?php

declare(strict_types=1);

namespace Kaly\Tests\TypeInference\PhpStan;

use Kaly\Util\Lists;

/**
 * Static-analysis fixture: never executed (no Test suffix), but analysed by
 * the direct PHPStan checks. Each assertType() call fails the build
 * when the inferred type drifts.
 *
 * @param array<array-key,string> $values
 */
function assertListsTypeInference(array $values): void
{
    \PHPStan\Testing\assertType('list<non-empty-string>', Lists::nonEmptyStrings($values));
    \PHPStan\Testing\assertType('list<non-empty-string>', Lists::split('fr,en'));
    \PHPStan\Testing\assertType('list<non-empty-string>', Lists::split('/a/ /b', '/', trim: false));
}
