<?php

declare(strict_types=1);

namespace Kaly\Tests\Mocks;

use Kaly\Http\Input\RequestInput;
use Kaly\Time\ParsableCivilDateInterface;

final readonly class InterfaceCivilInput implements RequestInput
{
    public function __construct(
        public ?ParsableCivilDateInterface $date = null,
    ) {}
}
