<?php

declare(strict_types=1);

namespace ContextualAccess\Input;

use Kaly\Http\Input\RequestInput;

final readonly class DocumentListInput implements RequestInput
{
    public function __construct(
        public int $page = 1,
        public int $pageSize = 2,
    ) {}
}
