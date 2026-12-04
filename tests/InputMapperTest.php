<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Http\Input\InputException;
use Kaly\Http\Input\InputMapper;
use Kaly\Http\Input\InputResult;
use Kaly\Http\Input\RequestInput;
use Kaly\Http\Input\ValidationException;
use Kaly\Tests\Mocks\AbstractCivilInput;
use Kaly\Tests\Mocks\AmbiguousCivilInput;
use Kaly\Tests\Mocks\CivilDateInput;
use Kaly\Tests\Mocks\FullInput;
use Kaly\Tests\Mocks\InterfaceCivilInput;
use Kaly\Tests\Mocks\NativeCivilTimeInput;
use Kaly\Tests\Mocks\OrderStatus;
use Kaly\Tests\Mocks\PaginationInput;
use Kaly\Tests\Mocks\Priority;
use Kaly\Tests\Mocks\SaveInput;
use Kaly\Tests\Mocks\TestCivilDateTime;
use Kaly\Tests\Mocks\TestCivilTimeOfDay;
use Kaly\Tests\Mocks\UnsupportedInput;
use Kaly\Time\CivilDate;
use Kaly\Util\Json;
use Kaly\Validation\ValidationResult;
use Kaly\Validation\Validator;
use LogicException;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;

class InputMapperTest extends TestCase
{
    /**
     * @param array<string,mixed> $query
     * @param array<string,mixed>|null $body
     * @param class-string<RequestInput> $class
     */
    private function map(array $query, ?array $body = null, string $class = FullInput::class): RequestInput
    {
        return $this->mapResult($query, $body, $class)->require();
    }

    /**
     * @template T of RequestInput
     * @param array<string,mixed> $query
     * @param array<string,mixed>|null $body
     * @param class-string<T> $class
     * @return InputResult<T>
     */
    private function mapResult(array $query, ?array $body = null, string $class = FullInput::class): InputResult
    {
        $request = (new ServerRequest('GET', '/'))->withQueryParams($query);
        if ($body !== null) {
            $request = $request->withParsedBody($body);
        }
        return (new InputMapper())->mapResult($request, $class);
    }

    public function testEveryScalarIsCoercedFromStrings(): void
    {
        $input = $this->map([
            'name' => 'hello',
            'page' => '3',
            'ratio' => '1.25',
            'active' => 'true',
        ]);

        $this->assertInstanceOf(FullInput::class, $input);
        $this->assertSame('hello', $input->name);
        $this->assertSame(3, $input->page);
        $this->assertSame(1.25, $input->ratio);
        $this->assertTrue($input->active);
    }

    public function testDefaultsAreLeftToTheConstructor(): void
    {
        $input = $this->map(['name' => 'hello']);

        $this->assertInstanceOf(FullInput::class, $input);
        $this->assertSame(1, $input->page);
        $this->assertSame(0.5, $input->ratio);
        $this->assertFalse($input->active);
        $this->assertSame([], $input->tags);
        $this->assertNull($input->status);
    }

    public function testAnEmptyValueIsTreatedAsAbsentExceptForStrings(): void
    {
        // A form posts all of its empty fields
        $input = $this->map(['name' => '', 'page' => '', 'status' => '']);

        $this->assertInstanceOf(FullInput::class, $input);
        $this->assertSame('', $input->name);
        $this->assertSame(1, $input->page);
        $this->assertNull($input->status);
    }

    public function testBackedEnumsAreResolved(): void
    {
        $input = $this->map(['name' => 'x', 'status' => 'archived', 'priority' => '2']);

        $this->assertInstanceOf(FullInput::class, $input);
        $this->assertSame(OrderStatus::Archived, $input->status);
        $this->assertSame(Priority::High, $input->priority);
    }

    public function testAnUnknownEnumCaseIsABadRequest(): void
    {
        try {
            $this->map(['name' => 'x', 'status' => 'nonsense']);
            $this->fail('mapping should have failed');
        } catch (InputException $exception) {
            $this->assertSame(400, $exception->status());
            $violations = $exception->validation()->violations();
            $this->assertCount(1, $violations);
            $this->assertSame('status', $violations[0]->field);
            $this->assertSame('enum', $violations[0]->code);
        }
    }

    public function testArraysComeFromRepeatedKeys(): void
    {
        $input = $this->map(['name' => 'x', 'tags' => ['a', 'b']]);

        $this->assertInstanceOf(FullInput::class, $input);
        $this->assertSame(['a', 'b'], $input->tags);
    }

    public function testAScalarIsNotAnArray(): void
    {
        try {
            $this->map(['name' => 'x', 'tags' => 'a,b']);
            $this->fail('mapping should have failed');
        } catch (InputException $exception) {
            $violations = $exception->validation()->violations();
            $this->assertCount(1, $violations);
            $this->assertSame('tags', $violations[0]->field);
            $this->assertSame('type_array', $violations[0]->code);
        }
    }

    public function testAnUncoercibleValueIsABadRequest(): void
    {
        try {
            $this->map(['name' => 'x', 'page' => 'abc']);
            $this->fail('mapping should have failed');
        } catch (InputException $exception) {
            $violations = $exception->validation()->violations();
            $this->assertCount(1, $violations);
            $this->assertSame('page', $violations[0]->field);
            $this->assertSame('type_int', $violations[0]->code);
        }
    }

    public function testAFloatIsNotAnInteger(): void
    {
        try {
            $this->map(['name' => 'x', 'page' => '1.5']);
            $this->fail('mapping should have failed');
        } catch (InputException $exception) {
            $this->assertSame('type_int', $exception->validation()->violations()[0]->code);
        }
    }

    public function testARequiredPropertyIsABadRequest(): void
    {
        try {
            $this->map([]);
            $this->fail('mapping should have failed');
        } catch (InputException $exception) {
            $violations = $exception->validation()->violations();
            $this->assertCount(1, $violations);
            $this->assertSame('name', $violations[0]->field);
            $this->assertSame('required', $violations[0]->code);
            $this->assertSame('input', $violations[0]->domain);
        }
    }

    public function testMappingErrorsAccumulateInsteadOfStoppingAtTheFirst(): void
    {
        $result = $this->mapResult(['page' => 'abc', 'ratio' => 'nonsense']);

        $this->assertFalse($result->isValid());
        $this->assertNull($result->input());
        $this->assertSame(400, $result->status());

        $fields = array_map(static fn($violation) => $violation->field, $result->validation()->violations());
        $this->assertContains('name', $fields);
        $this->assertContains('page', $fields);
        $this->assertContains('ratio', $fields);
    }

    public function testValuesKeepTheSubmittedDataBeforeCoercion(): void
    {
        $result = $this->mapResult(['name' => 'x', 'page' => 'abc']);

        $this->assertSame(['name' => 'x', 'page' => 'abc'], $result->values());
        $this->assertNull($result->input());
    }

    public function testTheBodyCompletesTheQuery(): void
    {
        $input = $this->map(['page' => '2'], ['name' => 'from body']);

        $this->assertInstanceOf(FullInput::class, $input);
        $this->assertSame('from body', $input->name);
        $this->assertSame(2, $input->page);
    }

    public function testTheSameValueSentTwiceIsAccepted(): void
    {
        // A client echoing the whole object back is legitimate
        $input = $this->map(['name' => 'x', 'page' => '2'], ['page' => 2]);

        $this->assertInstanceOf(FullInput::class, $input);
        $this->assertSame(2, $input->page);
    }

    public function testArraysCompareElementWiseAcrossEncodings(): void
    {
        // The query string has no types: ['1'] and [1] are the same repetition
        $input = $this->map(['name' => 'x', 'tags' => ['1', '2']], ['tags' => [1, 2]]);

        $this->assertInstanceOf(FullInput::class, $input);
        $this->assertSame([1, 2], $input->tags);
    }

    public function testReorderedArraysContradictEachOther(): void
    {
        // Keys and order are kept: only values are normalized, never structure
        $result = $this->mapResult(['name' => 'x', 'tags' => ['a', 'b']], ['tags' => [1 => 'b', 0 => 'a']]);

        $this->assertFalse($result->isValid());
        $this->assertSame('conflicting_values', $result->validation()->violations()[0]->code);
    }

    public function testContradictingValuesAreABadRequest(): void
    {
        $result = $this->mapResult(['name' => 'x', 'page' => '2'], ['page' => '15']);

        $this->assertFalse($result->isValid());
        $this->assertSame(400, $result->status());
        // The query value is kept for re-rendering
        $this->assertSame('2', $result->values()['page']);

        $violations = $result->validation()->violations();
        $this->assertCount(1, $violations);
        $this->assertSame('page', $violations[0]->field);
        $this->assertSame('conflicting_values', $violations[0]->code);
    }

    public function testAConflictOnAnIgnoredFieldIsABadRequest(): void
    {
        $result = $this->mapResult(['name' => 'x', 'ignored' => 'query'], ['ignored' => 'body']);

        $this->assertFalse($result->isValid());
        $this->assertSame(400, $result->status());
        $this->assertSame('query', $result->values()['ignored']);

        $violations = $result->validation()->violations();
        $this->assertCount(1, $violations);
        $this->assertSame('ignored', $violations[0]->field);
        $this->assertSame('conflicting_values', $violations[0]->code);
    }

    public function testEquivalentDuplicatesOnAnIgnoredFieldAreAccepted(): void
    {
        $result = $this->mapResult(['name' => 'x', 'ignored' => '2'], ['ignored' => 2]);

        $this->assertTrue($result->isValid());
        $this->assertInstanceOf(FullInput::class, $result->input());
    }

    public function testOrdinaryIgnoredFieldsAreAccepted(): void
    {
        $result = $this->mapResult(['name' => 'x', 'ignored' => 'query'], ['other' => 'body']);

        $this->assertTrue($result->isValid());
        $this->assertInstanceOf(FullInput::class, $result->input());
    }

    public function testValidationRunsAfterMapping(): void
    {
        $result = $this->mapResult(['page' => '2'], null, PaginationInput::class);
        $this->assertTrue($result->isValid());
        $this->assertNull($result->status());
        $this->assertInstanceOf(PaginationInput::class, $result->input());

        // Well typed, still refused: that is a 422, not a 400
        $result = $this->mapResult(['page' => '-4'], null, PaginationInput::class);
        $this->assertFalse($result->isValid());
        $this->assertSame(422, $result->status());
        $this->assertInstanceOf(PaginationInput::class, $result->input());

        $violations = $result->validation()->violations();
        $this->assertCount(1, $violations);
        $this->assertSame('page', $violations[0]->field);
        $this->assertSame('between_min', $violations[0]->code);
    }

    public function testRequireThrowsTheDocumentedStatus(): void
    {
        try {
            $this->map(['page' => '-4'], null, PaginationInput::class);
            $this->fail('mapping should have failed');
        } catch (ValidationException $exception) {
            $this->assertSame(422, $exception->status());
        }

        try {
            $this->map([]);
            $this->fail('mapping should have failed');
        } catch (InputException $exception) {
            $this->assertSame(400, $exception->status());
        }
    }

    public function testValidationIsSkippedWhenMappingFails(): void
    {
        // page is not an integer so no DTO exists: the between rule never runs
        $result = $this->mapResult(['page' => 'abc'], null, PaginationInput::class);

        $this->assertNull($result->input());
        $this->assertSame(400, $result->status());
        $this->assertSame(['type_int'], array_map(static fn($violation) => $violation->code, $result->validation()->violations()));
    }

    public function testExceptionsExposeTheFirstMessageAsTheirBody(): void
    {
        $validator = new Validator();
        $validator->notBlank('name', '');

        $this->assertSame('This value must not be blank', (new ValidationException($validator->result()))->getResponseBody());
        $this->assertSame('This value must not be blank', (new InputException($validator->result()))->getResponseBody());
        $this->assertSame(422, (new ValidationException($validator->result()))->status());
        $this->assertSame(400, (new InputException($validator->result()))->status());
    }

    public function testAnEmptyResultCannotBecomeAnException(): void
    {
        try {
            new ValidationException(new ValidationResult());
            $this->fail('an empty result should have failed');
        } catch (LogicException $exception) {
            $this->assertSame('Validation result must contain at least one violation', $exception->getMessage());
        }

        try {
            new InputException(new ValidationResult());
            $this->fail('an empty result should have failed');
        } catch (LogicException $exception) {
            $this->assertSame('Validation result must contain at least one violation', $exception->getMessage());
        }
    }

    public function testAnUnsupportedPropertyTypeIsAProgrammingError(): void
    {
        // Not a bad request: it would fail for every single client
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('unsupported type');
        $this->map(['when' => '2026-01-01'], null, UnsupportedInput::class);
    }

    public function testCivilDateTypesAreMappedFromWebFormats(): void
    {
        $input = $this->map(
            [
                'date' => '2024-02-29',
                'time' => '14:30:45.123',
                'dateTime' => '2024-02-29T14:30:45.123',
            ],
            null,
            CivilDateInput::class,
        );

        $this->assertInstanceOf(CivilDateInput::class, $input);
        $this->assertSame('2024-02-29', (string) $input->date);
        $this->assertSame('14:30:45.123', (string) $input->time);
        $this->assertSame('2024-02-29T14:30:45.123', (string) $input->dateTime);
        $this->assertNull($input->optional);
    }

    public function testNativeCivilTimeSurvivesInputMappingAndJsonAtFullPrecision(): void
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set('Europe/Brussels');

        try {
            $input = $this->mapResult([
                'time' => '02:30:00.123456789',
                'dateTime' => '2026-03-29T02:30:00.123456789',
            ], class: NativeCivilTimeInput::class)->require();
        } finally {
            date_default_timezone_set($previous);
        }

        $this->assertSame('{"time":"02:30:00.123456789","dateTime":"2026-03-29T02:30:00.123456789"}', Json::encode($input));
    }

    public function testCivilDateTypesRejectNonWebRepresentations(): void
    {
        $valid = [
            'date' => '2024-02-29',
            'time' => '14:30',
            'dateTime' => '2024-02-29T14:30',
        ];
        $cases = [
            ['date',     '2023-02-29',             'type_date'],
            ['date',     'tomorrow',               'type_date'],
            ['date',     '2024-02-29T14:30',       'type_date'],
            ['date',     '-0001-01-01',            'type_date'],
            ['date',     '0000-01-01',             'type_date'],
            ['date',     '10000-01-01',            'type_date'],
            ['time',     '24:00',                  'type_time'],
            ['time',     '14:60',                  'type_time'],
            ['time',     '2:30 pm',                'type_time'],
            ['dateTime', '2024-02-29 14:30',       'type_datetime'],
            ['dateTime', '2024-02-29T14:30+01:00', 'type_datetime'],
        ];

        foreach ($cases as [$field, $value, $code]) {
            try {
                $this->map(array_replace($valid, [$field => $value]), null, CivilDateInput::class);
                $this->fail(sprintf('%s should have been rejected', $value));
            } catch (InputException $exception) {
                $violation = $exception->validation()->violations()[0];
                $this->assertSame($field, $violation->field);
                $this->assertSame($code, $violation->code);
            }
        }
    }

    public function testCivilDateTypesReportAllInvalidFields(): void
    {
        $result = $this->mapResult(['date' => 'no', 'time' => 'no', 'dateTime' => 'no'], null, CivilDateInput::class);

        $this->assertFalse($result->isValid());
        $this->assertNull($result->input());
        $this->assertSame(
            ['type_date', 'type_time', 'type_datetime'],
            array_map(static fn($violation) => $violation->code, $result->validation()->violations()),
        );
    }

    public function testCivilDateTypesDoNotUseTheDefaultTimezone(): void
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set('Pacific/Auckland');

        try {
            $input = $this->map(
                [
                    'date' => '2026-11-28',
                    'time' => '23:30',
                    'dateTime' => '2026-11-28T23:30',
                ],
                null,
                CivilDateInput::class,
            );
        } finally {
            date_default_timezone_set($previous);
        }

        $this->assertInstanceOf(CivilDateInput::class, $input);
        $this->assertSame('2026-11-28', (string) $input->date);
        $this->assertSame('23:30:00', (string) $input->time);
        $this->assertSame('2026-11-28T23:30:00', (string) $input->dateTime);
    }

    public function testCivilDateInstancesAreAcceptedAsIs(): void
    {
        $date = CivilDate::parse('2026-11-28');
        $time = TestCivilTimeOfDay::parse('14:30:00');
        $dateTime = TestCivilDateTime::parse('2026-11-28T14:30:00');
        $this->assertNotNull($date);
        $this->assertNotNull($time);
        $this->assertNotNull($dateTime);

        $input = $this->map(
            [],
            [
                'date' => $date,
                'time' => $time,
                'dateTime' => $dateTime,
            ],
            CivilDateInput::class,
        );

        $this->assertInstanceOf(CivilDateInput::class, $input);
        $this->assertSame($date, $input->date);
        $this->assertSame($time, $input->time);
        $this->assertSame($dateTime, $input->dateTime);
    }

    public function testEmptyCivilDateFormValuesAreAbsent(): void
    {
        $input = $this->map(
            [
                'date' => '2026-11-28',
                'time' => '14:30',
                'dateTime' => '2026-11-28T14:30',
                'optional' => '',
            ],
            null,
            CivilDateInput::class,
        );

        $this->assertInstanceOf(CivilDateInput::class, $input);
        $this->assertNull($input->optional);
    }

    public function testEmptyCivilDateJsonValuesAreInvalid(): void
    {
        $request = (new ServerRequest('POST', '/'))
            ->withHeader('Content-Type', 'application/json')
            ->withParsedBody([
                'date' => '',
                'time' => '14:30',
                'dateTime' => '2026-11-28T14:30',
            ]);

        $result = (new InputMapper())->mapResult($request, CivilDateInput::class);

        $this->assertSame('type_date', $result->validation()->violations()[0]->code);
    }

    public function testCivilInterfaceFieldsAreProgrammingErrorsEvenWhenAbsent(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('must declare a concrete class');

        $this->map([], null, InterfaceCivilInput::class);
    }

    public function testAbstractCivilFieldsAreProgrammingErrorsEvenWhenAbsent(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('must declare a concrete class');

        $this->map([], null, AbstractCivilInput::class);
    }

    public function testAmbiguousCivilFieldsAreProgrammingErrors(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('more than one parsable civil contract');

        $this->map([], null, AmbiguousCivilInput::class);
    }

    public function testCivilJsonNullIsAcceptedForNullableFields(): void
    {
        $request = (new ServerRequest('POST', '/'))
            ->withHeader('Content-Type', 'application/json')
            ->withParsedBody([
                'date' => '2026-11-28',
                'time' => '14:30',
                'dateTime' => '2026-11-28T14:30',
                'optional' => null,
            ]);

        $input = (new InputMapper())->map($request, CivilDateInput::class);

        $this->assertNull($input->optional);
    }

    public function testCivilJsonNullIsRejectedForRequiredFields(): void
    {
        $request = (new ServerRequest('POST', '/'))
            ->withHeader('Content-Type', 'application/json')
            ->withParsedBody([
                'date' => null,
                'time' => '14:30',
                'dateTime' => '2026-11-28T14:30',
            ]);

        $result = (new InputMapper())->mapResult($request, CivilDateInput::class);

        $this->assertSame('null_not_allowed', $result->validation()->violations()[0]->code);
    }

    public function testBodyOnlyInputWorksWithoutAQueryString(): void
    {
        $input = $this->map([], ['test' => 'body'], SaveInput::class);
        $this->assertInstanceOf(SaveInput::class, $input);
        $this->assertSame('body', $input->test);
    }
}
