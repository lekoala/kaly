<?php

declare(strict_types=1);

namespace Kaly\Tests\Mocks;

use Kaly\Http\Input\RequestInput;

final readonly class AbstractCivilInput implements RequestInput
{
    public function __construct(
        public ?AbstractCivilDate $date = null,
    ) {}
}
