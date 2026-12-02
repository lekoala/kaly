<?php

declare(strict_types=1);

namespace Kaly\Tests;

use ArrayObject;
use Kaly\Ex;
use Kaly\Util\Arr;
use Kaly\Util\Fs;
use Kaly\Util\Lists;
use Kaly\Util\Str;
use PHPUnit\Framework\TestCase;
use stdClass;

class UtilTest extends TestCase
{
    public function testCamelize(): void
    {
        $arr = [
            'my_string' => 'My_string',
            'my-string' => 'MyString',
            'mystring' => 'Mystring',
            'Mystring' => 'Mystring',
            'MYSTRING' => 'MYSTRING',
            'MySTRING' => 'MySTRING',
            // utf 8 support
            'MySTRINGÜ' => 'MySTRINGÜ',
            'üstring' => 'Üstring',
        ];
        foreach ($arr as $str => $expected) {
            $this->assertEquals($expected, Str::camelize($str));
        }
    }

    public function testDecamelize(): void
    {
        $arr = [
            'My_string' => 'my_string',
            'myString' => 'my-string',
            'mySTRING' => 'my-string',
            'my_STR_ing' => 'my_str_ing',
            'mystring' => 'mystring',
            'Mystring' => 'mystring',
            'my-string' => 'my-string',
            // Lowercasing is unicode-aware; the case boundary split stays ASCII
            'my-stringÜ' => 'my-stringü',
            'ümy-string' => 'ümy-string',
        ];
        foreach ($arr as $str => $expected) {
            $this->assertEquals($expected, Str::decamelize($str));
        }
    }

    public function testStrtotitle(): void
    {
        $str = "\"or else it doesn't, you know. the name of the song is called 'haddocks' eyes.'\"";
        $expected = "\"Or Else It Doesn't, You Know. The Name Of The Song Is Called 'Haddocks' Eyes.'\"";
        $this->assertEquals($expected, Str::ucWords($str));
    }

    public function testCaseHelpersAreMultibyteSafe(): void
    {
        $this->assertSame('Éclair', Str::ucFirst('éclair'));
        $this->assertSame('ÉCLAIR', Str::upper('éclair'));
        $this->assertSame('éclair', Str::lower('Éclair'));
        $this->assertSame('', Str::ucFirst(null));
        // PHP's own helpers are byte-oriented and would cut the accent in half
        $this->assertSame('éclair', Str::lower('ÉCLAIR'));
    }

    public function testSlug(): void
    {
        $this->assertSame('my-page', Str::slug('My Page'));
        $this->assertSame('a-b', Str::slug('a  --  b'));
        $this->assertSame('', Str::slug(''));
        $this->assertSame('', Str::slug(null));
        // No slug carries a leading or trailing separator, whichever branch runs
        // (ext-intl is only suggested, the fallback already trimmed)
        $this->assertSame('my-page', Str::slug('  My Page  '));
        // An underscore is dropped rather than turned into a separator
        $this->assertSame('mypage', Str::slug('my_page'));
        $this->assertSame('hello-world-2', Str::slug('hello-world-2'));
        $this->assertSame('2-hello', Str::slug('2-hello'));
        $this->assertSame('2026-10-08', Str::slug('2026-10-08'));
        $this->assertSame('a-b-2', Str::slug('a  --  b -- 2'));
        $this->assertSame('0', Str::slug('0'));
    }

    public function testEncodingHelpers(): void
    {
        $this->assertTrue(Str::isUtf8('déjà vu'));
        $this->assertFalse(Str::isUtf8("\xC3\x28"));
        $this->assertTrue(Str::isUtf8(''));
        $this->assertTrue(Str::isUtf8(null));

        // Valid utf-8 is returned untouched, never double encoded. The guard
        // runs before the conversion, so $fromEncoding is not consulted here.
        $this->assertSame('déjà', Str::toUtf8('déjà'));
        $this->assertSame('', Str::toUtf8(null));

        $latin = Str::convertEncoding('déjà', 'ISO-8859-1', 'UTF-8');
        $this->assertNotSame('déjà', $latin);
        $this->assertFalse(Str::isUtf8($latin));
        // toUtf8() reads as UTF-8, fromUtf8() writes as UTF-8
        $this->assertSame('déjà', Str::toUtf8($latin, 'ISO-8859-1'));
        $this->assertSame($latin, Str::fromUtf8('déjà', 'ISO-8859-1'));
    }

    public function testTruncate(): void
    {
        $this->assertSame('abc...', Str::truncate('abcdef', 3));
        $this->assertSame('abc', Str::truncate('abc', 10));
        $this->assertSame('', Str::truncate(null));
        $this->assertSame('ab!', Str::truncate('abcdef', 2, '!'));
        $this->assertSame('abc', Str::truncate("  <b>abc</b>\n", 3));
        $this->assertSame('ab...', Str::truncate('ab cdef', 3));
        $this->assertSame('éàü...', Str::truncate('éàüöç', 3));
        $this->assertSame('éàü', Str::truncate('éàü', 3));
    }

    /**
     * stringify() names a value for a debug dump, it does not format it.
     */
    public function testStringify(): void
    {
        $this->assertSame('text', Str::stringify('text'));
        $this->assertSame('42', Str::stringify(42));
        $this->assertSame('3.5', Str::stringify(3.5));
        $this->assertSame('(bool) true', Str::stringify(true));
        $this->assertSame('(bool) false', Str::stringify(false));
        $this->assertSame('null', Str::stringify(null));
        $this->assertSame('{"a":1}', Str::stringify(['a' => 1]));
        $this->assertSame('My\String', Str::stringify(new class {
            public function __toString(): string
            {
                return 'My\String';
            }
        }));
        $this->assertSame(self::class, Str::stringify($this));
    }

    public function testArrMapAssoc(): void
    {
        // keys are preserved, as the docblock example assumes
        $this->assertSame(['a' => 'a=1', 'b' => 'b=2'], Arr::mapAssoc(static fn(string $key, int $value): string => $key . '=' . $value, [
            'a' => 1,
            'b' => 2,
        ]));
    }

    public function testArrIndexByUsesDerivedKeysInInputOrder(): void
    {
        $this->assertSame(
            [2 => '2', '01' => '01', 'alpha' => 'alpha'],
            Arr::indexBy(['first' => '2', 'second' => '01', 4 => 'alpha'], static fn(string $value): string => $value),
        );
        $this->assertSame([], Arr::indexBy([], static fn(mixed $value): int => 1));
    }

    public function testArrIndexByRejectsDuplicateNormalizedKeysEvenWithNullValues(): void
    {
        $this->expectException(Ex::class);
        $this->expectExceptionMessage('Index keys must be unique');

        Arr::indexBy([null, '1'], static fn(?string $value): int|string => $value ?? 1);
    }

    public function testArrGroupByPreservesGroupAndValueOrder(): void
    {
        $this->assertSame(
            [1 => [1, '1'], 'alpha' => ['alpha', 'alpha'], '01' => ['01']],
            Arr::groupBy(['first' => 1, 'alpha', '1', '01', 'alpha'], static fn(int|string $value): int|string => $value),
        );
        $this->assertSame([], Arr::groupBy([], static fn(mixed $value): int => 1));
    }

    public function testListsFilterReindexesAsList(): void
    {
        // A raw array_filter would keep keys 1 and 3 here
        $this->assertSame(
            ['b', 'd'],
            Lists::filter(['a', 'b', 'c', 'd'], static fn(string $value): bool => $value === 'b' || $value === 'd'),
        );
        // Associative inputs are accepted; their keys are discarded
        $this->assertSame(
            ['b', 'd'],
            Lists::filter(
                ['first' => 'a', 'second' => 'b', 'third' => 'c', 'fourth' => 'd'],
                static fn(string $value): bool => $value === 'b' || $value === 'd',
            ),
        );
        $this->assertSame([], Lists::filter([], static fn(mixed $value): bool => true));
    }

    public function testListsNonNullDropsOnlyNull(): void
    {
        $this->assertSame(['a', 0, false, ''], Lists::nonNull(['a', null, 0, false, '', null]));
        // Associative inputs keep their order and are reindexed
        $this->assertSame(['a', 'b'], Lists::nonNull(['first' => 'a', 'skip' => null, 'second' => 'b']));
        $this->assertSame([], Lists::nonNull([]));
    }

    public function testListsNonEmptyStringsDropsOnlyEmptyStrings(): void
    {
        $this->assertSame(['a', '0', ' '], Lists::nonEmptyStrings(['a', '', '0', ' ', '']));
        // Associative inputs keep their order and are reindexed
        $this->assertSame(['a', 'b'], Lists::nonEmptyStrings(['first' => 'a', 'skip' => '', 'second' => 'b']));
        $this->assertSame([], Lists::nonEmptyStrings([]));
    }

    public function testListsInstancesOfKeepsMatchingInstances(): void
    {
        $first = new stdClass();
        $subclass = new class extends stdClass {};
        $other = new ArrayObject();
        $this->assertSame(
            [$first, $subclass],
            Lists::instancesOf(['first' => $first, 'other' => $other, 'value' => 'nope', 'subclass' => $subclass], stdClass::class),
        );
        $this->assertSame([], Lists::instancesOf([], stdClass::class));
    }

    public function testListsUniquePreservesOrderAndStrictTypes(): void
    {
        $this->assertSame([1, '1', 2], Lists::unique([1, '1', 1, 2, '1']));
        $this->assertSame(['1', '01'], Lists::unique(['1', '01', '1']));
        $this->assertSame(['', 'a'], Lists::unique(['', '', 'a']));
        // Associative inputs keep the order of first occurrence and are reindexed
        $this->assertSame([1, 2], Lists::unique(['first' => 1, 'second' => 1, 'third' => 2]));
        $this->assertSame([], Lists::unique([]));
    }

    public function testListsUniqueDeduplicatesEnumCasesByClass(): void
    {
        $this->assertSame(
            [UtilUniqueStatus::Active, UtilOtherStatus::Active, UtilUniqueStatus::Inactive],
            Lists::unique([
                UtilUniqueStatus::Active,
                UtilOtherStatus::Active,
                UtilUniqueStatus::Active,
                UtilUniqueStatus::Inactive,
                UtilOtherStatus::Active,
            ]),
        );
        $this->assertSame([UtilPureFlag::On, UtilPureFlag::Off], Lists::unique([UtilPureFlag::On, UtilPureFlag::Off, UtilPureFlag::On]));
    }

    public function testListsUniqueRejectsUnsupportedValues(): void
    {
        foreach ([1.0, true, null, [], new stdClass()] as $value) {
            try {
                Lists::unique([$value]);
                $this->fail('Unsupported values must be rejected');
            } catch (Ex $e) {
                $this->assertSame('Only int, string and enum values can be deduplicated', $e->getMessage());
            }
        }
    }

    public function testListsSplit(): void
    {
        $this->assertSame(['fr', 'en'], Lists::split('fr,en'));
        $this->assertSame(['fr', 'en'], Lists::split(' fr , en '));
        $this->assertSame(['a', 'b'], Lists::split('a,,b'));
        $this->assertSame(['a', 'b'], Lists::split('a, ,b'));
        $this->assertSame([], Lists::split(''));
        $this->assertSame([], Lists::split(' , '));
        $this->assertSame(['a', 'b'], Lists::split('a;b', ';'));
    }

    public function testListsSplitCanPreserveWhitespace(): void
    {
        $this->assertSame(['a', 'b'], Lists::split('/a/b/', '/', trim: false));
        $this->assertSame(['a', 'b'], Lists::split('/a//b/', '/', trim: false));
        $this->assertSame(['a', '0', 'b'], Lists::split('/a/0/b', '/', trim: false));
        $this->assertSame(['a', ' ', 'b'], Lists::split('/a/ /b', '/', trim: false));
        $this->assertSame(['a', 'foo ', 'b'], Lists::split('/a/foo /b', '/', trim: false));
        $this->assertSame([], Lists::split('/', '/', trim: false));

        $this->assertSame(['a', 'b'], Lists::split('/a/ /b', '/'));
        $this->assertSame(['a', 'foo', 'b'], Lists::split('/a/foo /b', '/'));
    }

    public function testHasDotSegment(): void
    {
        $this->assertTrue(Fs::hasDotSegment('.env'));
        $this->assertTrue(Fs::hasDotSegment('a/.git/config'));
        $this->assertTrue(Fs::hasDotSegment('a/../b'));
        $this->assertTrue(Fs::hasDotSegment('a//b'));
        $this->assertFalse(Fs::hasDotSegment('a/b.txt'));
        $this->assertFalse(Fs::hasDotSegment('file.txt'));
    }

    public function testRemoveDir(): void
    {
        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kaly-rmdir-' . uniqid();
        Fs::putFile($dir . '/a/b/c.txt', 'x');
        $this->assertFileExists($dir . '/a/b/c.txt');

        Fs::removeDir($dir);
        $this->assertFileDoesNotExist($dir);
        // A missing directory is a no-op
        Fs::removeDir($dir);
    }

    public function testArrayMergeDistinct(): void
    {
        $arr1 = [
            'one',
        ];
        $arr2 = [
            'two',
        ];

        $res = Arr::mergeDistinct($arr1, $arr2);
        $this->assertEquals(['one', 'two'], $res);

        $arr1 = [
            'key' => 'wrong',
        ];
        $arr2 = [
            'key' => 'right',
        ];

        $res = Arr::mergeDistinct($arr1, $arr2);
        $this->assertEquals(['key' => 'right'], $res);

        $arr1 = [
            'key' => ['one'],
        ];
        $arr2 = [
            'key' => ['two'],
        ];

        $res = Arr::mergeDistinct($arr1, $arr2);
        $this->assertEquals(['key' => ['one', 'two']], $res);
    }
}

enum UtilUniqueStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
}

enum UtilOtherStatus: string
{
    case Active = 'active';
}

enum UtilPureFlag
{
    case On;
    case Off;
}
