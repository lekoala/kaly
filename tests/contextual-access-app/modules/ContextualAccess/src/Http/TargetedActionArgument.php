<?php

declare(strict_types=1);

namespace ContextualAccess\Http;

use ContextualAccess\Domain\OrganizationPermission;

/**
 * Explicit registration of one action argument resolution.
 */
final readonly class TargetedActionArgument
{
    public function __construct(
        public string $parameter,
        public OrganizationPermission $permission,
    ) {}
}
