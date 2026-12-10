<?php

declare(strict_types=1);

namespace ContextualAccess\Http\Middleware;

use ContextualAccess\Domain\OrganizationAccess;
use ContextualAccess\Domain\OrganizationAccessContext;
use ContextualAccess\Domain\OrganizationId;
use ContextualAccess\Domain\OrganizationPermission;
use ContextualAccess\Http\CurrentActor;
use Kaly\Core\HttpContext;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Approach 3 prototype: transmit one strongly typed object through the PSR request.
 */
abstract readonly class AbstractOrganizationContextMiddleware implements MiddlewareInterface
{
    public function __construct(
        private OrganizationAccess $access,
        private CurrentActor $actor,
    ) {}

    abstract protected function permission(): OrganizationPermission;

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $ctx = HttpContext::from($request);
        $organizationId = $ctx->route()->params[0] ?? null;
        if (!is_string($organizationId)) {
            throw new LogicException('Organization context middleware requires the organization route parameter first');
        }

        $context = $this->access->require($this->actor->id($ctx), new OrganizationId($organizationId), $this->permission());

        return $handler->handle($request->withAttribute(OrganizationAccessContext::class, $context));
    }
}
