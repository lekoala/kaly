<?php

declare(strict_types=1);

namespace ContextualAccess\Domain;

enum GlobalPermission: string
{
    case AdminAccess = 'global.admin-access';
}
