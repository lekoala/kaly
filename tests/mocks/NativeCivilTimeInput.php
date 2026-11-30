<?php

declare(strict_types=1);

namespace Kaly\Tests\Mocks;

use Kaly\Http\Input\RequestInput;
use Kaly\Time\CivilDateTime;
use Kaly\Time\CivilTimeOfDay;

final readonly class NativeCivilTimeInput implements RequestInput
{
    public function __construct(
        public CivilTimeOfDay $time,
        public CivilDateTime $dateTime,
    ) {}
}
