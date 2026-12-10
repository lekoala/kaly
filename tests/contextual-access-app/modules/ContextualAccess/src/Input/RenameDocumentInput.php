<?php

declare(strict_types=1);

namespace ContextualAccess\Input;

use Kaly\Http\Input\RequestInput;

final readonly class RenameDocumentInput implements RequestInput
{
    public function __construct(
        public string $title = '',
    ) {}
}
