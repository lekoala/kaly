<?php

declare(strict_types=1);

namespace Kaly\Http\Exception;

use Kaly\Http\Method;
use Throwable;

/**
 * Thrown when a route exists but not for the request HTTP method.
 * Results in a 405 response with an Allow header listing valid methods.
 */
final class MethodNotAllowedException extends HttpException
{
    /**
     * @var string[]
     */
    public readonly array $allowedMethods;

    /**
     * @param string[] $allowedMethods
     */
    public function __construct(array $allowedMethods = [], string $message = '', ?Throwable $previous = null)
    {
        $this->allowedMethods = Method::normalizeList($allowedMethods);
        $headers = $this->allowedMethods === [] ? [] : ['Allow' => implode(', ', $this->allowedMethods)];

        parent::__construct($message ?: 'Method not allowed', 405, $headers, $previous);
    }

    public function getResponseBody(): string
    {
        return '';
    }
}
