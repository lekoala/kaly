<?php

declare(strict_types=1);

namespace App\Controller;

// A convention controller visible only in this CLI process.
final class PayloadController
{
    /** @return array{ok:bool,items:list<int>} */
    public function index(): array
    {
        return ['ok' => true, 'items' => [1, 2, 3]];
    }
}
