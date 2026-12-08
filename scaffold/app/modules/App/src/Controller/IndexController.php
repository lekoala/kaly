<?php

declare(strict_types=1);

namespace App\Controller;

final class IndexController
{
    /**
     * Actions can return HTML, JSON data, a View,
     * a JsonResult or a PSR-7 response.
     */
    public function index(): string
    {
        return 'Hello, Kaly!';
    }
}
