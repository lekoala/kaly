<?php

declare(strict_types=1);

namespace ContextualAccess\Domain;

enum DocumentStatus: string
{
    case Open = 'open';
    case Locked = 'locked';
}
