<?php

declare(strict_types=1);

namespace ContextualAccess\Domain;

use Kaly\Auth\PermissionSet;

final class InMemoryMembershipRepository
{
    /** @var array<string,list<OrganizationPermission>> */
    private array $memberships = [];

    /** @var array<string,true> */
    private array $revoked = [];

    public int $permissionReads = 0;

    public function __construct()
    {
        $this->grant('alice', 'org-a', [OrganizationPermission::Read, OrganizationPermission::Write, OrganizationPermission::Settings]);
        $this->grant('alice', 'org-b', [OrganizationPermission::Read]);
        $this->grant('bob', 'org-a', [OrganizationPermission::Read, OrganizationPermission::Write]);
    }

    /** @param list<OrganizationPermission> $permissions */
    public function grant(string $user, string $organization, array $permissions): void
    {
        $this->memberships[$this->key(new UserId($user), new OrganizationId($organization))] = $permissions;
        unset($this->revoked[$this->key(new UserId($user), new OrganizationId($organization))]);
    }

    public function revoke(UserId $user, OrganizationId $organization): void
    {
        $this->revoked[$this->key($user, $organization)] = true;
    }

    public function restore(UserId $user, OrganizationId $organization): void
    {
        unset($this->revoked[$this->key($user, $organization)]);
    }

    public function revokePermission(UserId $user, OrganizationId $organization, OrganizationPermission $permission): void
    {
        $key = $this->key($user, $organization);
        $this->memberships[$key] = array_values(array_filter(
            $this->memberships[$key] ?? [],
            static fn(OrganizationPermission $current): bool => $current !== $permission,
        ));
    }

    public function permissionsFor(UserId $user, OrganizationId $organization): ?PermissionSet
    {
        $this->permissionReads++;
        $key = $this->key($user, $organization);
        if (isset($this->revoked[$key]) || !isset($this->memberships[$key])) {
            return null;
        }

        return new PermissionSet($this->memberships[$key]);
    }

    /** @return list<OrganizationId> */
    public function organizationIdsWith(UserId $user, OrganizationPermission $permission): array
    {
        $this->permissionReads++;
        $ids = [];
        foreach ($this->memberships as $key => $permissions) {
            [$memberUser, $organization] = explode('|', $key, 2);
            if ($memberUser === $user->value && !isset($this->revoked[$key]) && in_array($permission, $permissions, true)) {
                $ids[] = new OrganizationId($organization);
            }
        }
        return $ids;
    }

    public function resetReads(): void
    {
        $this->permissionReads = 0;
    }

    private function key(UserId $user, OrganizationId $organization): string
    {
        return $user->value . '|' . $organization->value;
    }
}
