<?php

declare(strict_types=1);

namespace ContextualAccess\Controller;

use ContextualAccess\Domain\OrganizationAccess;
use ContextualAccess\Domain\OrganizationAccessContext;
use ContextualAccess\Domain\OrganizationId;
use ContextualAccess\Domain\OrganizationPermission;
use ContextualAccess\Http\CurrentActor;
use Kaly\Core\AbstractController;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Application controller helper: resolution and authorization are one operation.
 */
abstract class OrganizationController extends AbstractController
{
    public function __construct(
        ServerRequestInterface $request,
        private OrganizationAccess $access,
        private CurrentActor $actor,
    ) {
        parent::__construct($request);
    }

    protected function actorId(): \ContextualAccess\Domain\UserId
    {
        return $this->actor->id($this->ctx());
    }

    protected function organizationAccess(string $organizationId, OrganizationPermission $permission): OrganizationAccessContext
    {
        return $this->access->require($this->actorId(), new OrganizationId($organizationId), $permission);
    }
}
