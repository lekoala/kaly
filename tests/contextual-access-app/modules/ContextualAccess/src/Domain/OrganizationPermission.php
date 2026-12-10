<?php

declare(strict_types=1);

namespace ContextualAccess\Domain;

enum OrganizationPermission: string
{
    case Read = 'organization.read';
    case Write = 'organization.write';
    case Settings = 'organization.settings';
}
