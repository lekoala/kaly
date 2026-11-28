<?php

declare(strict_types=1);

namespace Kaly\Tests\Contract\GeneratorFixtures\Source;

final class Stable
{
    public const VERSION = '1';

    public string $name = 'x';

    protected string $hidden = 'y';

    public function greeting(string $name = 'world'): string
    {
        return "Hello {$name}";
    }

    protected function hiddenMethod(): void {}
}
