<?php

declare(strict_types=1);

namespace Kaly\Auth;

use BackedEnum;
use LogicException;

/**
 * The identity established for the current request.
 *
 * The principal is any application object (User, Admin, ApiClient...): Kaly
 * never decides what a user is. Permissions are a projection built at
 * authentication time and reloaded on every request, never stored.
 */
final class Authentication
{
    private ?object $resolvedPrincipal = null;

    /**
     * The capabilities attached to the current identity.
     */
    public private(set) PermissionSet $permissions;

    /**
     * The authenticated principal, or an exception when anonymous.
     */
    public object $principal {
        get => $this->resolvedPrincipal ?? throw new LogicException('The request is not authenticated');
    }

    public function __construct()
    {
        $this->permissions = new PermissionSet();
    }

    public function isAuthenticated(): bool
    {
        return $this->resolvedPrincipal !== null;
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    public function principalAs(string $class): object
    {
        $principal = $this->principal;

        if (!$principal instanceof $class) {
            throw new LogicException("Authenticated principal is not an instance of {$class}");
        }

        return $principal;
    }

    /**
     * Establish or replace the identity of the request.
     *
     * Permissions are built before anything is replaced: a failure leaves
     * the previous identity untouched.
     *
     * @param iterable<string|BackedEnum>|PermissionSet $permissions
     */
    public function authenticate(object $principal, iterable $permissions = []): void
    {
        $set = $permissions instanceof PermissionSet ? $permissions : new PermissionSet($permissions);
        $this->resolvedPrincipal = $principal;
        $this->permissions = $set;
    }

    public function allows(string|BackedEnum $permission): bool
    {
        return $this->isAuthenticated() && $this->permissions->allows($permission);
    }

    public function clear(): void
    {
        $this->resolvedPrincipal = null;
        $this->permissions = new PermissionSet();
    }
}
