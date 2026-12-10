<?php

declare(strict_types=1);

namespace ContextualAccess\Controller;

use ContextualAccess\Domain\AccessDeniedException;
use ContextualAccess\Domain\OrganizationAccess;
use ContextualAccess\Domain\OrganizationAccessContext;
use ContextualAccess\Domain\OrganizationId;
use ContextualAccess\Domain\OrganizationPermission;
use ContextualAccess\Domain\User;
use ContextualAccess\Domain\UserId;
use Kaly\Core\AbstractController;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Application controller helper: resolution and authorization are one operation.
 */
abstract class ApplicationController extends AbstractController
{
    public function __construct(
        ServerRequestInterface $request,
        private OrganizationAccess $access,
    ) {
        parent::__construct($request);
    }

    protected function actorId(): UserId
    {
        $auth = $this->ctx()->auth();
        if (!$auth->isAuthenticated()) {
            throw AccessDeniedException::unauthenticated();
        }

        return $auth->principalAs(User::class)->id;
    }

    protected function organizationAccess(string $organizationId, OrganizationPermission $permission): OrganizationAccessContext
    {
        return $this->access->require($this->actorId(), new OrganizationId($organizationId), $permission);
    }
}
