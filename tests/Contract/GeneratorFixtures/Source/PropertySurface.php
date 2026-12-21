<?php

declare(strict_types=1);

namespace Kaly\Tests\Contract\GeneratorFixtures\Source;

final class PropertySurface
{
    public string $stored = 'x';

    public private(set) string $controlled = 'y';

    public protected(set) string $inherited = 'z';

    public string $derived {
        get => 'derived';
    }

    public private(set) string $lazy {
        get => $this->lazy ??= 'lazy';
    }

    public string $projected {
        get => $this->stored;
    }
}
