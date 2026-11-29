<?php

declare(strict_types=1);

namespace Kaly\Tests;

use DateTimeImmutable;
use DateTimeZone;
use Kaly\Ex;
use Kaly\Time\CivilDate;
use Kaly\Time\CivilDateInterface;
use Kaly\Time\ParsableCivilDateInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CivilDateTest extends TestCase
{
    private function date(string $value): CivilDate
    {
        $date = CivilDate::parse($value);
        $this->assertNotNull($date, sprintf('"%s" should parse as a civil date', $value));

        return $date;
    }

    /** @return iterable<string, array{string}> */
    public static function validDates(): iterable
    {
        yield 'leap day' => ['2024-02-29'];
        yield 'minimum year' => ['0001-01-01'];
        yield 'maximum year' => ['9999-12-31'];
        yield 'end of month' => ['2026-04-30'];
    }

    #[DataProvider('validDates')]
    public function testValidDatesParse(string $value): void
    {
        $date = $this->date($value);

        $this->assertSame($value, $date->toString());
        $this->assertSame($value, (string) $date);
        $this->assertTrue(CivilDate::isValid($value));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidDates(): iterable
    {
        yield 'impossible day' => ['2026-02-31'];
        yield 'non-leap day' => ['2023-02-29'];
        yield 'century non-leap' => ['1900-02-29'];
        yield 'zero year' => ['0000-01-01'];
        yield 'expanded year' => ['10000-01-01'];
        yield 'negative year' => ['-0001-01-01'];
        yield 'signed year' => ['+2026-01-01'];
        yield 'unpadded month' => ['2026-1-01'];
        yield 'month 13' => ['2026-13-01'];
        yield 'month zero' => ['2026-00-01'];
        yield 'day zero' => ['2026-01-00'];
        yield 'instant' => ['2026-01-01T00:00:00'];
        yield 'offset' => ['2026-01-01+01:00'];
        yield 'surrounding space' => [' 2026-01-01'];
        yield 'trailing newline' => ["2026-01-01\n"];
        yield 'dots' => ['2026.01.01'];
        yield 'empty' => [''];
    }

    #[DataProvider('invalidDates')]
    public function testInvalidDatesAreRejectedWithoutThrowing(string $value): void
    {
        $this->assertNull(CivilDate::parse($value));
        $this->assertFalse(CivilDate::isValid($value));
    }

    public function testTheContractsAreImplemented(): void
    {
        $date = $this->date('2026-11-28');

        $this->assertInstanceOf(CivilDateInterface::class, $date);
        $this->assertInstanceOf(ParsableCivilDateInterface::class, $date);
        $this->assertInstanceOf(\Stringable::class, $date);
        $this->assertInstanceOf(\JsonSerializable::class, $date);
        $this->assertSame('"2026-11-28"', json_encode($date, JSON_THROW_ON_ERROR));
    }

    public function testComparisonIsZoneIndependent(): void
    {
        $early = $this->date('2026-11-28');
        $late = $this->date('2026-11-29');

        $this->assertTrue($early->equals($this->date('2026-11-28')));
        $this->assertFalse($early->equals($late));
        $this->assertTrue($early->isBefore($late));
        $this->assertFalse($early->isAfter($late));
        $this->assertTrue($late->isAfter($early));
    }

    public function testDayArithmeticCrossesMonthsAndYears(): void
    {
        $this->assertSame('2026-01-01', $this->date('2025-12-31')->plusDays(1)->toString());
        $this->assertSame('2024-03-01', $this->date('2024-02-28')->plusDays(2)->toString());
        $this->assertSame('2023-12-31', $this->date('2024-01-01')->minusDays(1)->toString());
        $this->assertSame('2026-11-28', $this->date('2026-11-28')->plusDays(0)->toString());
    }

    public function testMonthArithmeticKeepsPhpRollover(): void
    {
        $january = $this->date('2026-01-31');

        $this->assertSame('2026-03-03', $january->plusMonths(1)->toString());
        $this->assertSame('2026-02-03', $january->plusMonths(1)->minusMonths(1)->toString());
        $this->assertSame('2025-12-31', $this->date('2026-01-31')->minusMonths(1)->toString());
    }

    public function testYearArithmeticKeepsThePhpLeapDayRule(): void
    {
        $this->assertSame('2001-03-01', $this->date('2000-02-29')->plusYears(1)->toString());
        $this->assertSame('2025-02-28', $this->date('2026-02-28')->minusYears(1)->toString());
    }

    public function testArithmeticCannotLeaveTheSupportedRange(): void
    {
        $this->expectException(Ex::class);
        $this->date('9999-12-31')->plusDays(1);
    }

    public function testSubtractionCannotLeaveTheSupportedRange(): void
    {
        $this->expectException(Ex::class);
        $this->date('0001-01-01')->minusDays(1);
    }

    public function testMonthArithmeticCannotLeaveTheSupportedRange(): void
    {
        $this->expectException(Ex::class);
        $this->date('9999-12-31')->plusMonths(1);
    }

    public function testExtremeDeltasAreRejected(): void
    {
        $this->expectException(Ex::class);
        $this->date('2026-11-28')->plusDays(PHP_INT_MAX);
    }

    public function testExtremeNegativeDeltasAreRejected(): void
    {
        $this->expectException(Ex::class);
        $this->date('2026-11-28')->minusDays(PHP_INT_MIN);
    }

    public function testArithmeticDoesNotWrapAroundTheIntegerRange(): void
    {
        // PHP's modify() wrapped this move back to 2026-02-22 before the bound existed.
        $this->expectException(Ex::class);
        $this->date('2026-01-01')->plusYears(584_554_049_254);
    }

    /** @return iterable<string, array{string, int}> */
    public static function deltasBeyondTheSupportedRange(): iterable
    {
        yield 'days' => ['plusDays', 3_660_001];
        yield 'months' => ['plusMonths', 120_001];
        yield 'years' => ['plusYears', 10_001];
        yield 'negative days' => ['minusDays', 3_660_001];
        yield 'negative months' => ['minusMonths', 120_001];
        yield 'negative years' => ['minusYears', 10_001];
    }

    #[DataProvider('deltasBeyondTheSupportedRange')]
    public function testDeltasBeyondTheSupportedRangeAreRejected(string $method, int $amount): void
    {
        $this->expectException(Ex::class);
        $this->date('2026-01-01')->$method($amount);
    }

    public function testFromInstantUsesTheNamedZone(): void
    {
        $instant = new DateTimeImmutable('2026-11-28T23:30:00Z');

        $this->assertSame('2026-11-29', CivilDate::fromInstant($instant, new DateTimeZone('Pacific/Auckland'))->toString());
        $this->assertSame('2026-11-28', CivilDate::fromInstant($instant, new DateTimeZone('UTC'))->toString());
        $this->assertSame('2026-11-28', CivilDate::fromInstant($instant, new DateTimeZone('America/New_York'))->toString());
    }

    public function testFromInstantRejectsAnOutOfRangeLocalDate(): void
    {
        $this->expectException(Ex::class);
        CivilDate::fromInstant(new DateTimeImmutable('9999-12-31T23:00:00Z'), new DateTimeZone('Pacific/Kiritimati'));
    }

    /** @return iterable<string, array{string, string}> */
    public static function startOfDayCases(): iterable
    {
        yield 'regular day' => ['2026-11-29', 'Europe/Brussels'];
        yield 'fixed offset' => ['2026-11-29', '+05:30'];
        yield 'utc' => ['2026-11-29', 'UTC'];
        yield 'quarter-hour offset' => ['2026-11-29', 'Asia/Kathmandu'];
        yield 'midnight skipped' => ['2018-11-04', 'America/Sao_Paulo'];
        yield 'midnight repeated' => ['1939-11-19', 'Africa/Algiers'];
        yield 'minimum year' => ['0001-01-01', 'Europe/Brussels'];
        yield 'maximum year' => ['9999-12-31', 'Pacific/Kiritimati'];
    }

    #[DataProvider('startOfDayCases')]
    public function testStartOfDayReturnsTheFirstInstantOfTheDay(string $value, string $zone): void
    {
        $timezone = new DateTimeZone($zone);
        $start = $this->date($value)->startOfDayIn($timezone);

        $this->assertSame($zone, $start->getTimezone()->getName());
        $this->assertSame($value, $start->format('Y-m-d'));
        $previous = (new DateTimeImmutable('@' . ($start->getTimestamp() - 1)))->setTimezone($timezone);
        $this->assertNotSame($value, $previous->format('Y-m-d'));
    }

    public function testStartOfDayUsesTheFirstValidInstantWhenMidnightIsSkipped(): void
    {
        // Sao Paulo jumped from 00:00 to 01:00 on 2018-11-04.
        $start = $this->date('2018-11-04')->startOfDayIn(new DateTimeZone('America/Sao_Paulo'));

        $this->assertSame('2018-11-04 01:00:00-02:00', $start->format('Y-m-d H:i:sP'));
    }

    public function testStartOfDayKeepsTheFirstRepeatedMidnight(): void
    {
        // Algiers repeated 00:00 on 1939-11-19: PHP's native parse returns the second one.
        $start = $this->date('1939-11-19')->startOfDayIn(new DateTimeZone('Africa/Algiers'));

        $this->assertSame('1939-11-19 00:00:00+01:00', $start->format('Y-m-d H:i:sP'));
    }

    public function testStartOfDayRejectsADayTheZoneSkipped(): void
    {
        // Samoa removed 2011-12-30 entirely.
        $this->expectException(Ex::class);
        $this->date('2011-12-30')->startOfDayIn(new DateTimeZone('Pacific/Apia'));
    }
}
