<?php

declare(strict_types=1);

namespace Kaly\Http\Exception;

use Throwable;

/**
 * The operation cannot produce a representation the client accepts.
 *
 * Content negotiation belongs to the application; this exception only carries
 * the standard 406 status and a public message.
 */
final class NotAcceptableException extends HttpException
{
    public function __construct(string $message = 'Not acceptable', ?Throwable $previous = null)
    {
        parent::__construct($message, 406, [], $previous);
    }
}
