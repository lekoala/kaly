<?php

declare(strict_types=1);

namespace Kaly\Tests\TypeInference\Mago;

use Kaly\Util\Assert;
use stdClass;

/** @param non-empty-string $value */
function requireAssertNonEmptyString(string $value): void {}

/** @param positive-int $value */
function requireAssertPositiveInteger(int $value): void {}

function requireAssertStdClass(stdClass $value): void {}

/** @param list<stdClass> $values */
function requireAssertStdClassList(array $values): void {}

function assertStringNotEmptyMagoType(mixed $input): void
{
    requireAssertNonEmptyString(Assert::stringNotEmpty($input));
}

function assertPositiveIntegerMagoType(mixed $input): void
{
    requireAssertPositiveInteger(Assert::positiveInteger($input));
}

function assertNotNullMagoInputNarrowing(?stdClass $maybe): void
{
    // Mago does not evaluate the conditional return type, so this covers the
    // input assertion rather than passing Assert::notNull($maybe) directly.
    Assert::notNull($maybe);
    requireAssertStdClass($maybe);
}

function assertInstanceOfMagoType(mixed $input): void
{
    requireAssertStdClass(Assert::instanceOf($input, stdClass::class));
}

function assertAllInstanceOfMagoType(mixed $input): void
{
    requireAssertStdClassList(Assert::allInstanceOf($input, stdClass::class));
}
