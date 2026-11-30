<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Time\CivilDateTime;
use Kaly\Time\CivilTimeOfDay;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CivilTimeTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function times(): iterable
    {
        yield 'midnight' => ['00:00', '00:00:00'];
        yield 'seconds' => ['09:30:12', '09:30:12'];
        yield 'trailing zeros' => ['09:30:00.1200', '09:30:00.12'];
        yield 'zero fraction' => ['09:30:00.000000000', '09:30:00'];
        yield 'one nanosecond' => ['09:30:00.000000001', '09:30:00.000000001'];
        yield 'end of day' => ['23:59:59.999999999', '23:59:59.999999999'];
    }

    #[DataProvider('times')]
    public function testCanonicalTimes(string $input, string $canonical): void
    {
        $time = CivilTimeOfDay::parse($input);
        $this->assertNotNull($time);
        $this->assertSame($canonical, $time->toString());
        $this->assertSame($canonical, (string) $time);
        $this->assertTrue(CivilTimeOfDay::isValid($input));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidTimes(): iterable
    {
        yield 'end of day notation' => ['24:00'];
        yield 'minute overflow' => ['09:60'];
        yield 'leap second' => ['09:30:60'];
        yield 'unpadded hour' => ['9:30'];
        yield 'fraction without seconds' => ['09:30.1'];
        yield 'empty fraction' => ['09:30:00.'];
        yield 'excess precision' => ['09:30:00.1234567890'];
        yield 'offset' => ['09:30+02:00'];
        yield 'leading space' => [' 09:30'];
        yield 'trailing newline' => ["09:30\n"];
    }

    #[DataProvider('invalidTimes')]
    public function testInvalidTimesAreRejected(string $input): void
    {
        $this->assertNull(CivilTimeOfDay::parse($input));
        $this->assertFalse(CivilTimeOfDay::isValid($input));
        $this->assertNull(CivilDateTime::parse('2024-02-29T' . $input));
    }

    public function testDateTimeUsesCalendarDatesAndCanonicalTimes(): void
    {
        $dateTime = CivilDateTime::parse('2024-02-29T09:30:00.1200');
        $this->assertNotNull($dateTime);
        $this->assertSame('2024-02-29T09:30:00.12', $dateTime->toString());
        $this->assertSame('2024-02-29T09:30:00.12', (string) $dateTime);
        $this->assertTrue(CivilDateTime::isValid('2024-02-29T09:30'));
        $this->assertFalse(CivilDateTime::isValid('2023-02-29T09:30'));
        $this->assertNull(CivilDateTime::parse('0000-01-01T09:30'));
        $this->assertNull(CivilDateTime::parse('2024-02-29 09:30'));
        $this->assertNull(CivilDateTime::parse('2024-02-29t09:30'));
        $this->assertNull(CivilDateTime::parse('2024-02-29T09:30Z'));
    }

    public function testTimeComparisonUsesAllNineFractionDigits(): void
    {
        $first = CivilTimeOfDay::parse('09:30:00.12345678');
        $same = CivilTimeOfDay::parse('09:30:00.123456780');
        $later = CivilTimeOfDay::parse('09:30:00.123456781');
        $this->assertNotNull($first);
        $this->assertNotNull($same);
        $this->assertNotNull($later);

        $this->assertTrue($first->equals($same));
        $this->assertFalse($first->equals($later));
        $this->assertFalse($first->isBefore($same));
        $this->assertTrue($first->isBefore($later));
        $this->assertTrue($later->isAfter($first));
    }

    public function testDateTimeComparisonOrdersByDateThenTime(): void
    {
        $first = CivilDateTime::parse('2024-02-29T23:59:59.999999999');
        $midnight = CivilDateTime::parse('2024-03-01T00:00');
        $same = CivilDateTime::parse('2024-03-01T00:00:00.0');
        $later = CivilDateTime::parse('2024-03-01T00:00:00.000000001');
        $this->assertNotNull($first);
        $this->assertNotNull($midnight);
        $this->assertNotNull($same);
        $this->assertNotNull($later);

        $this->assertTrue($midnight->equals($same));
        $this->assertTrue($first->isBefore($midnight));
        $this->assertTrue($midnight->isBefore($later));
        $this->assertTrue($later->isAfter($midnight));
    }
}
