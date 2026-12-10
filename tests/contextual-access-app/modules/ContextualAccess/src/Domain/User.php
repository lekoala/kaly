<?php

declare(strict_types=1);

namespace ContextualAccess\Domain;

use Kaly\Auth\PermissionSet;

final readonly class User
{
    public function __construct(
        public UserId $id,
        public string $name,
        public PermissionSet $globalPermissions,
    ) {}
}
