<?php

declare(strict_types=1);

namespace ContextualAccess\Http\Middleware;

use ContextualAccess\Domain\OrganizationPermission;

final readonly class RequireOrganizationSettingsMiddleware extends AbstractOrganizationContextMiddleware
{
    protected function permission(): OrganizationPermission
    {
        return OrganizationPermission::Settings;
    }
}
