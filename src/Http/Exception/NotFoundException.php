<?php

declare(strict_types=1);

namespace Kaly\Http\Exception;

use Throwable;

/**
 * The resource does not exist, or the url reaches nothing.
 *
 * The body stays empty: whether a resource exists is the application's
 * business, and a 404 must not tell the client more than that. The message
 * names classes and resolvers and only ever shows up on the debug page.
 *
 * Applications may extend this class for a domain-specific 404: the subclass
 * keeps the status, the empty body and catches on NotFoundException. Extend
 * HttpException directly when a custom response body or another status is
 * needed.
 */
class NotFoundException extends HttpException
{
    public function __construct(string $message = '', ?Throwable $previous = null)
    {
        parent::__construct($message ?: 'Not found', 404, [], $previous);
    }

    public function getResponseBody(): string
    {
        return '';
    }
}
