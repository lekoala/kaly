<?php

declare(strict_types=1);

namespace ContextualAccess\Domain;

final readonly class OrganizationAccess
{
    public function __construct(
        private InMemoryMembershipRepository $memberships,
    ) {}

    /**
     * Resolve the current relation and require one of its capabilities in the
     * same operation, so the context returned is already justified.
     */
    public function require(UserId $actorId, OrganizationId $organizationId, OrganizationPermission $permission): OrganizationAccessContext
    {
        $context = $this->forOrganization($actorId, $organizationId);
        $context->require($permission);

        return $context;
    }

    public function forOrganization(UserId $actorId, OrganizationId $organizationId): OrganizationAccessContext
    {
        $permissions = $this->memberships->permissionsFor($actorId, $organizationId);
        if ($permissions === null) {
            throw AccessDeniedException::missingRelation();
        }

        return new OrganizationAccessContext($actorId, $organizationId, $permissions);
    }
}
