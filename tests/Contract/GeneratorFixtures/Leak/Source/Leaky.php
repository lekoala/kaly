<?php

declare(strict_types=1);

namespace Kaly\Tests\Contract\GeneratorFixtures\Leak\Source;

final class Leaky
{
    public function use(InternalThing $thing): void {}
}
