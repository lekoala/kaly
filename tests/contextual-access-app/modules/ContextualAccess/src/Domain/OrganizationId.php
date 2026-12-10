<?php

declare(strict_types=1);

namespace ContextualAccess\Domain;

use InvalidArgumentException;

final readonly class OrganizationId
{
    public function __construct(
        public string $value,
    ) {
        if ($value === '') {
            throw new InvalidArgumentException('Organization id must not be empty');
        }
    }
}
