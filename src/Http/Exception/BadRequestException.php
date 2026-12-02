<?php

declare(strict_types=1);

namespace Kaly\Http\Exception;

use Throwable;

final class BadRequestException extends HttpException
{
    public function __construct(string $message = 'Bad request', ?Throwable $previous = null)
    {
        parent::__construct($message, 400, [], $previous);
    }
}
