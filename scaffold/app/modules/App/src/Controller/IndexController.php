<?php

declare(strict_types=1);

namespace App\Controller;

final class IndexController
{
    // GET / reaches this method by convention.
    // Constructor dependencies are injected; action parameters come from the URL.
    // See vendor/lekoala/kaly/docs/routing.md.
    public function index(): string
    {
        return 'Hello, Kaly!';
    }
}
