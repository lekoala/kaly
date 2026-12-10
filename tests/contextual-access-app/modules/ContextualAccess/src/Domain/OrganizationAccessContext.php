<?php

declare(strict_types=1);

namespace ContextualAccess\Domain;

use Kaly\Auth\PermissionSet;

/**
 * A short-lived snapshot of the capabilities produced by one organization relation.
 */
final readonly class OrganizationAccessContext
{
    public function __construct(
        public UserId $actorId,
        public OrganizationId $organizationId,
        private PermissionSet $permissions,
    ) {}

    public function allows(OrganizationPermission $permission): bool
    {
        return $this->permissions->allows($permission);
    }

    public function require(OrganizationPermission $permission): void
    {
        if (!$this->allows($permission)) {
            throw AccessDeniedException::permission($permission);
        }
    }
}
