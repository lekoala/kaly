<?php

declare(strict_types=1);

namespace {{namespace}}\Controller;

final class IndexController
{
    // GET /{{module-id}} reaches this method by convention.
    public function index(): string
    {
        return '{{module}}';
    }
}
