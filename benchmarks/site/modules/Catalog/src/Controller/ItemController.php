<?php

declare(strict_types=1);

namespace Catalog\Controller;

use Kaly\Core\HttpContext;

final class ItemController
{
    public function __construct(
        private HttpContext $context,
    ) {}

    public function index(): string
    {
        return $this->context->locale();
    }

    public function detail(string $slug): string
    {
        return $slug;
    }

    public function editGet(string $slug): string
    {
        return $slug;
    }

    public function savePost(): string
    {
        $data = $this->context->request()->getParsedBody();
        return is_array($data) ? (string) $data['name'] : '';
    }

    public function links(): string
    {
        $links = [];
        for ($i = 0; $i < 50; $i++) {
            $links[] = $this->context->url('catalog:detail', ['slug' => "item-{$i}", 'page' => $i]);
        }
        return implode("\n", $links);
    }
}
