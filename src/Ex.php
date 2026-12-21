<?php

declare(strict_types=1);

namespace Kaly;

use Exception;
use Kaly\Http\Exception\HttpException;
use Kaly\Mago\Attribute\Sealed;
use Kaly\Router\RouteGenerationException;
use Kaly\Util\ArgsInputException;

/**
 * Base exception for Kaly errors.
 *
 * A bare marker: it says the failure is the framework's, the configuration's
 * or an invariant's, without claiming anything more. A non-HTTP failure
 * carries no status; the client-facing ones extend Kaly\Http\Exception\HttpException.
 * Applications extend RuntimeException, DomainException or HttpException
 * instead of deriving from this marker directly.
 */
#[Sealed(HttpException::class, RouteGenerationException::class, ArgsInputException::class)]
class Ex extends Exception {}
