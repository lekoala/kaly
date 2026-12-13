<?php

declare(strict_types=1);

namespace {{namespace}}\Controller;

final class IndexController
{
    // GET /{{module-id}} reaches this method by convention.
    // Constructor dependencies are injected.
    // Actions may declare route parameters and one trailing RequestInput parameter.
    public function index(): string
    {
        return '{{module}}';
    }
}
