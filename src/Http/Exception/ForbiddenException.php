<?php

declare(strict_types=1);

namespace Kaly\Http\Exception;

use Throwable;

/**
 * The client is authenticated but not allowed to perform this request.
 *
 * The body stays empty like any other client error: what the user is allowed
 * to do is the application's decision, not the framework's.
 *
 * Applications may extend this class for a domain-specific 403: the subclass
 * keeps the status, the empty body and catches on ForbiddenException. Extend
 * HttpException directly when a custom response body or another status is
 * needed.
 */
class ForbiddenException extends HttpException
{
    public function __construct(string $message = '', ?Throwable $previous = null)
    {
        parent::__construct($message ?: 'Forbidden', 403, [], $previous);
    }

    public function getResponseBody(): string
    {
        return '';
    }
}
