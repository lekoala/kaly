<?php

declare(strict_types=1);

namespace Kaly\Tests\Mocks;

use Kaly\Http\Input\RequestInput;
use Kaly\Time\CivilDate;

final readonly class CivilDateInput implements RequestInput
{
    public function __construct(
        public CivilDate $date,
        public TestCivilTimeOfDay $time,
        public TestCivilDateTime $dateTime,
        public ?CivilDate $optional = null,
    ) {}
}
