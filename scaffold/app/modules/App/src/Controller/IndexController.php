<?php

declare(strict_types=1);

namespace App\Controller;

final class IndexController
{
    // GET / reaches this method by convention.
    // Constructor dependencies are injected.
    // Actions may declare route parameters and one trailing RequestInput parameter.
    // See vendor/lekoala/kaly/docs/first-feature.md.
    public function index(): string
    {
        return 'Hello, Kaly!';
    }
}
