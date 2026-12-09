<?php

declare(strict_types=1);

namespace Kaly\Util;

use Kaly\Ex;

/**
 * Invalid command line input for a declared `bin/*.php` script contract.
 *
 * This type distinguishes user input errors from programming errors, which
 * remain plain `Kaly\Ex` failures.
 */
final class ArgsInputException extends Ex {}
