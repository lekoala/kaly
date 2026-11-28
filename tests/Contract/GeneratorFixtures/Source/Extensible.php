<?php

declare(strict_types=1);

namespace Kaly\Tests\Contract\GeneratorFixtures\Source;

class Extensible
{
    protected string $state = 'idle';

    protected function hook(): void {}
}
