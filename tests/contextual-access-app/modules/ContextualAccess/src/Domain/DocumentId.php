<?php

declare(strict_types=1);

namespace ContextualAccess\Domain;

use InvalidArgumentException;

final readonly class DocumentId
{
    public function __construct(
        public string $value,
    ) {
        if ($value === '') {
            throw new InvalidArgumentException('Document id must not be empty');
        }
    }
}
