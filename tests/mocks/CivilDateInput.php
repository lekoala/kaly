<?php

declare(strict_types=1);

namespace Kaly\Tests\Mocks;

use Brick\DateTime\LocalDate;
use Brick\DateTime\LocalDateTime;
use Brick\DateTime\LocalTime;
use Kaly\Http\Input\RequestInput;

final readonly class CivilDateInput implements RequestInput
{
    public function __construct(
        public LocalDate $date,
        public LocalTime $time,
        public LocalDateTime $dateTime,
        public ?LocalDate $optional = null,
    ) {}
}
