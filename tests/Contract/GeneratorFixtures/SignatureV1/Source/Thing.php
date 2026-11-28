<?php

declare(strict_types=1);

namespace Kaly\Tests\Contract\GeneratorFixtures\SignatureV1\Source;

final class Thing
{
    public function greet(string $name): string
    {
        return "Hello {$name}";
    }
}
