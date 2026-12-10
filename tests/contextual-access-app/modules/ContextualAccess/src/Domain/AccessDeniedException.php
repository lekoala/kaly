<?php

declare(strict_types=1);

namespace ContextualAccess\Domain;

use RuntimeException;

final class AccessDeniedException extends RuntimeException
{
    public static function unauthenticated(): self
    {
        return new self('An authenticated actor is required');
    }

    public static function missingRelation(): self
    {
        return new self('The actor has no active relation with this organization');
    }

    public static function permission(OrganizationPermission $permission): self
    {
        return new self("Missing organization permission '{$permission->value}'");
    }

    public static function resource(): self
    {
        return new self('The resource is not accessible in this organization context');
    }
}
