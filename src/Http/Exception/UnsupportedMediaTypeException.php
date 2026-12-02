<?php

declare(strict_types=1);

namespace Kaly\Http\Exception;

use Throwable;

/**
 * The request body uses a media type the operation does not accept.
 *
 * Applications decide which representations an operation accepts; this
 * exception only carries the standard 415 status and a public message.
 */
final class UnsupportedMediaTypeException extends HttpException
{
    public function __construct(string $message = 'Unsupported media type', ?Throwable $previous = null)
    {
        parent::__construct($message, 415, [], $previous);
    }
}
