<?php

declare(strict_types=1);

namespace Kaly\Tests\Contract\GeneratorFixtures\SignatureV2\Source;

final class Thing
{
    public function greet(?string $name = null): string
    {
        return 'Hello ' . ($name ?? 'world');
    }
}
