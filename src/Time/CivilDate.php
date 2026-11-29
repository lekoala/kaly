<?php

declare(strict_types=1);

namespace Kaly\Time;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use JsonSerializable;
use Kaly\Ex;
use Stringable;

/**
 * One calendar day, without a time of day or a timezone.
 *
 * The `YYYY-MM-DD` shape and the calendar round-trip are the constructor's
 * contract: `2026-02-31` matches the shape yet is not a day, so a value that
 * reaches this object is always a real date between `0001-01-01` and
 * `9999-12-31`. Comparison, equality and day arithmetic are therefore
 * zone-independent.
 *
 * A day and an instant never convert implicitly. {@see self::fromInstant()}
 * and {@see self::startOfDayIn()} are the two bridges, and both name the zone
 * the conversion happens in.
 */
final readonly class CivilDate implements ParsableCivilDateInterface, Stringable, JsonSerializable
{
    private const PATTERN = '/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D';

    private const DAY_SECONDS = 86_400;

    /**
     * A move beyond these bounds necessarily leaves 0001-9999, and keeps PHP's
     * own date arithmetic away from an overflow that could wrap back into range.
     */
    private const MAX_DAYS = 3_660_000;

    private const MAX_MONTHS = 120_000;

    private const MAX_YEARS = 10_000;

    private function __construct(
        private string $value,
    ) {}

    public static function parse(string $value): ?static
    {
        if (preg_match(self::PATTERN, $value, $matches) !== 1 || (int) $matches[1] < 1) {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return new self($value);
    }

    public static function isValid(string $value): bool
    {
        return self::parse($value) !== null;
    }

    /**
     * The civil day the instant falls on, in the named zone.
     */
    public static function fromInstant(DateTimeInterface $instant, DateTimeZone $zone): static
    {
        $local = DateTimeImmutable::createFromInterface($instant)->setTimezone($zone);

        return self::parse($local->format('Y-m-d')) ?? throw new Ex('The instant falls outside the supported civil date range');
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }

    public function jsonSerialize(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function isBefore(self $other): bool
    {
        return $this->value < $other->value;
    }

    public function isAfter(self $other): bool
    {
        return $this->value > $other->value;
    }

    public function plusDays(int $days): static
    {
        return $this->shift($days, 'days', false);
    }

    public function minusDays(int $days): static
    {
        return $this->shift($days, 'days', true);
    }

    /**
     * Calendar-month arithmetic with PHP's own month-length rule: a day the target
     * month does not have rolls into the next month (`2026-01-31` plus one month
     * is `2026-03-03`), so an addition followed by its subtraction does not
     * necessarily return the original day.
     */
    public function plusMonths(int $months): static
    {
        return $this->shift($months, 'months', false);
    }

    public function minusMonths(int $months): static
    {
        return $this->shift($months, 'months', true);
    }

    /**
     * Calendar-year arithmetic with PHP's own leap-day rule: `2000-02-29` plus one
     * year is `2001-03-01`, so the result is not necessarily the same day.
     */
    public function plusYears(int $years): static
    {
        return $this->shift($years, 'years', false);
    }

    public function minusYears(int $years): static
    {
        return $this->shift($years, 'years', true);
    }

    /**
     * The first instant whose local date is this day, in the given zone.
     *
     * A day whose midnight is skipped by a timezone transition starts at the first
     * valid instant of the day. A day that does not exist at all in the zone (a
     * whole date removed by a historical transition) has no such instant and
     * raises a `Kaly\Ex`.
     */
    public function startOfDayIn(DateTimeZone $zone): DateTimeImmutable
    {
        $wall = $this->atUtcMidnight()->getTimestamp();
        $native = DateTimeImmutable::createFromFormat('!Y-m-d', $this->value, $zone);
        if ($native === false) {
            throw new Ex('The civil date does not parse back in the requested zone');
        }

        /** @var list<int> $candidates */
        $candidates = [$native->getTimestamp()];
        $transitions = $zone->getTransitions($wall - (2 * self::DAY_SECONDS), $wall + (2 * self::DAY_SECONDS));
        if (is_array($transitions)) {
            foreach ($transitions as $transition) {
                // Midnight read with the offset that transition applies, then the
                // transition instant itself, which covers a gap at midnight.
                $candidates[] = $wall - $transition['offset'];
                $candidates[] = $transition['ts'];
            }
        }

        $first = null;
        foreach (array_unique($candidates) as $timestamp) {
            $instant = (new DateTimeImmutable('@' . $timestamp))->setTimezone($zone);
            if ($instant->format('Y-m-d') !== $this->value) {
                continue;
            }
            if ($first === null || $timestamp < $first) {
                $first = $timestamp;
            }
        }

        if ($first === null) {
            throw new Ex(sprintf('The civil date %s does not exist in %s', $this->value, $zone->getName()));
        }

        return (new DateTimeImmutable('@' . $first))->setTimezone($zone);
    }

    /**
     * @param 'days'|'months'|'years' $unit
     */
    private function shift(int $amount, string $unit, bool $negate): static
    {
        $limit = match ($unit) {
            'days' => self::MAX_DAYS,
            'months' => self::MAX_MONTHS,
            'years' => self::MAX_YEARS,
        };
        if ($amount > $limit || $amount < -$limit) {
            throw new Ex('A civil date cannot move that far');
        }

        $delta = $negate ? -$amount : $amount;
        $moved = $this->atUtcMidnight()->modify(sprintf('%+d %s', $delta, $unit));

        return self::parse($moved->format('Y-m-d')) ?? throw new Ex('The civil date would leave the supported 0001-9999 range');
    }

    private function atUtcMidnight(): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $this->value, new DateTimeZone('UTC'));
        if ($date === false) {
            throw new Ex('The civil date does not parse back as a UTC midnight');
        }

        return $date;
    }
}
