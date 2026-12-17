<?php

declare(strict_types=1);

namespace Kaly\I18n;

use Kaly\Ex;

/**
 * Stateless locale helpers.
 *
 * Parsing and validating a locale string belongs here, not on a translator
 * implementation: the locale is resolved from the request (routing, headers)
 * before any translation happens.
 */
final class Locale
{
    // ISO 639 2 or 3, or 4 for future use, alpha
    public const LANGUAGE = 'language';
    // ISO 15924 4 alpha
    public const SCRIPT = 'script';
    // ISO 3166-1 2 alpha or 3 digit
    public const COUNTRY = 'country';
    public const PRIVATE = 'private';

    private const PATTERN =
        '/^(?<language>[A-Za-z]{2,4})'
            . '([_-](?<script>[A-Za-z]{4}))?'
            . '([_-](?<country>[A-Za-z]{2}|[0-9]{3}))?'
            . '([_-]x[_-](?<private>[A-Za-z0-9-_]+))?$/';

    /**
     * @return array<string, string>
     */
    public static function parse(string $locale): array
    {
        $matches = [];
        $results = preg_match(self::PATTERN, $locale, $matches);
        if (!$results) {
            throw new Ex("Failed to parse locale string '{$locale}'");
        }
        $matches = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
        $matches['script'] ??= '';
        $matches['country'] ??= '';
        $matches['private'] ??= '';
        return $matches;
    }

    public static function language(string $locale): string
    {
        return strtolower(explode('-', str_replace('_', '-', $locale), 3)[0]);
    }

    /** Normalize spelling without validating the locale. */
    public static function normalize(string $locale): string
    {
        return strtolower(str_replace('_', '-', $locale));
    }

    public static function isValid(string $locale): bool
    {
        return preg_match(self::PATTERN, $locale) === 1;
    }
}
