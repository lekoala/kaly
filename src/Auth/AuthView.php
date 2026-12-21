<?php

declare(strict_types=1);

namespace Kaly\Auth;

use BackedEnum;

/**
 * The read-only face of the request authentication for templates.
 *
 * Controllers and middlewares mutate Authentication, templates only observe
 * it: no authenticate() or clear() is reachable from here, and an anonymous
 * request reads as null instead of throwing.
 */
final class AuthView
{
    public function __construct(
        private readonly Authentication $auth,
    ) {}

    /**
     * The authenticated principal, or null for an anonymous request.
     */
    public ?object $principal {
        get => $this->auth->isAuthenticated() ? $this->auth->principal : null;
    }

    public function isAuthenticated(): bool
    {
        return $this->auth->isAuthenticated();
    }

    public function allows(string|BackedEnum $permission): bool
    {
        return $this->auth->allows($permission);
    }
}
