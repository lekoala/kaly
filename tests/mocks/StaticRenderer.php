<?php

declare(strict_types=1);

namespace Kaly\Tests\Mocks;

use Kaly\View\RendererInterface;

final class StaticRenderer implements RendererInterface
{
    public function __construct(
        private readonly string $html,
    ) {}

    public function render(string $template, array $data = [], array $shared = []): string
    {
        return $this->html;
    }
}
