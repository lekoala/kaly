<?php

declare(strict_types=1);

namespace ContextualAccess\Http\Middleware;

use ContextualAccess\Domain\AccessDeniedException;
use Kaly\Http\Exception\ForbiddenException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Transport translation of the application authorization failure.
 */
final class AccessDeniedHttpMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (AccessDeniedException $exception) {
            throw new ForbiddenException(previous: $exception);
        }
    }
}
