<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Http\Accept;
use Kaly\Http\AcceptLanguage;
use Kaly\Http\MediaType;
use PHPUnit\Framework\TestCase;

final class MediaTypeTest extends TestCase
{
    public function testSeparatorsAndEmptyFields(): void
    {
        $this->assertSame([''], MediaType::splitOn('', ','));
        $this->assertSame(['', 'a', '', 'b', ''], MediaType::splitOn(',a,,b,', ','));
        $this->assertSame(['a::b'], MediaType::splitOn('a::b', '::'));
        $this->assertSame(['aéb'], MediaType::splitOn('aéb', 'é'));
        $this->assertSame(['a,b'], MediaType::splitOn('a,b', ''));
        $this->assertSame(['a"b"c'], MediaType::splitOn('a"b"c', '"'));
    }

    public function testQuotedDelimitersAndIncompleteValues(): void
    {
        foreach (['"a;b"', '"a\";b"', '"a\\\\"'] as $value) {
            $this->assertSame([$value, 'c'], MediaType::splitOn($value . ';c', ';'));
        }
        $this->assertSame(['a', '"b;c'], MediaType::splitOn('a;"b;c', ';'));
        $this->assertSame('a;b', MediaType::parse('text/plain; name="a;b"')?->params['name']);
        $this->assertSame([], MediaType::parse('application/json')?->params);
    }

    public function testConsumersKeepQuotedAndUnquotedWeights(): void
    {
        $accept = Accept::parse('text/html;note="x,y";q=0.4, application/json');
        $this->assertSame(0.4, $accept->qualityFor('text', 'html'));
        $this->assertSame(1.0, $accept->qualityFor('application', 'json'));
        $languages = AcceptLanguage::parse('fr;q="0.7", en;q=0.8, de;q=oops');
        $this->assertSame('en', $languages->best());
        $this->assertSame(0.7, $languages->qualityFor('fr'));
        $this->assertSame(0.0, $languages->qualityFor('de'));
    }
}
