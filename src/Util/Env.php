<?php

declare(strict_types=1);

namespace Kaly\Util;

use Kaly\Ex;

/**
 * Values loaded or written by Kaly live in $_ENV as strings.
 * Values from the host process are also read via getenv(), so a real
 * environment variable is visible even when `variables_order` does not
 * contain `E` (the php.ini-production/development default) and $_ENV
 * stays empty. Kaly never calls putenv().
 *
 * Types are converted when getting the values. This is due to the fact
 * that values provided by the environment are provided as string in most cases
 *
 * @link https://github.com/vlucas/phpdotenv#putenv-and-getenv
 */
final class Env
{
    private const KEY_CHARS = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_';

    /**
     * Parse and validate a .env file without touching the environment
     *
     * Use it to check the versioned `.env` in a test.
     *
     * @return array<string,string>
     * @throws Ex
     */
    public static function parse(string $envFile): array
    {
        error_clear_last();
        $contents = @file_get_contents($envFile, true);
        if ($contents === false) {
            $reason = trim(error_get_last()['message'] ?? 'unknown error');
            throw new Ex("Failed to parse `{$envFile}`: {$reason}");
        }

        try {
            return static::parseString($contents);
        } catch (Ex $e) {
            throw new Ex("Failed to parse `{$envFile}`: {$e->getMessage()}");
        }
    }

    /**
     * Parse dotenv contents without reading process or environment state
     *
     * The grammar is deliberately small: ASCII variable names, raw string
     * values, optional quotes, hash comments and multiline quoted values.
     * Values are never interpolated or evaluated.
     *
     * @return array<string,string>
     * @throws Ex
     */
    public static function parseString(string $source): array
    {
        if (str_starts_with($source, "\xEF\xBB\xBF")) {
            $source = substr($source, 3);
        }
        $source = str_replace(["\r\n", "\r"], "\n", $source);

        $nulPos = strpos($source, "\0");
        if ($nulPos !== false) {
            $nulLine = 1 + substr_count(substr($source, 0, $nulPos), "\n");
            throw new Ex("Invalid dotenv syntax on line {$nulLine}: unexpected NUL byte");
        }

        /** @var array<string,string> $values */
        $values = [];
        $length = strlen($source);
        $pos = 0;
        $line = 1;

        while ($pos < $length) {
            static::skipHorizontalWhitespace($source, $length, $pos);
            if ($pos >= $length) {
                break;
            }

            if ($source[$pos] === "\n") {
                $pos++;
                $line++;
                continue;
            }

            // A full-line semicolon comment remains accepted for legacy files,
            // but semicolons never truncate values inline.
            if ($source[$pos] === '#' || $source[$pos] === ';') {
                static::skipLine($source, $length, $pos);
                continue;
            }

            static::consumeExportPrefix($source, $length, $pos);
            $key = static::parseKey($source, $length, $pos, $line);

            static::skipHorizontalWhitespace($source, $length, $pos);
            if ($pos >= $length || $source[$pos] !== '=') {
                static::syntaxError($line, 'expected KEY=value');
            }
            $pos++;
            static::skipHorizontalWhitespace($source, $length, $pos);

            if (array_key_exists($key, $values)) {
                static::syntaxError($line, "duplicate environment variable `{$key}`");
            }

            $quote = $pos < $length ? $source[$pos] : '';
            if ($quote === '"' || $quote === "'") {
                $value = static::parseQuotedValue($source, $length, $pos, $line, $quote, $key);
                static::finishQuotedEntry($source, $length, $pos, $line, $key);
            } else {
                $value = static::parseUnquotedValue($source, $length, $pos);
            }

            $values[$key] = $value;
        }

        return $values;
    }

    private static function skipHorizontalWhitespace(string $source, int $length, int &$pos): void
    {
        if ($pos < $length) {
            $pos += strspn($source, " \t", $pos);
        }
    }

    private static function skipLine(string $source, int $length, int &$pos): void
    {
        $lineEnd = strpos($source, "\n", $pos);
        $pos = $lineEnd === false ? $length : $lineEnd;
    }

    private static function consumeExportPrefix(string $source, int $length, int &$pos): void
    {
        if (
            substr_compare($source, 'export', $pos, 6) !== 0
            || ($pos + 6) >= $length
            || $source[$pos + 6] !== ' ' && $source[$pos + 6] !== "\t"
        ) {
            return;
        }

        $exportEnd = $pos + 6;
        static::skipHorizontalWhitespace($source, $length, $exportEnd);
        if ($exportEnd < $length && static::isKeyStart($source[$exportEnd])) {
            $pos = $exportEnd;
        }
    }

    private static function parseKey(string $source, int $length, int &$pos, int $line): string
    {
        if ($pos >= $length || !static::isKeyStart($source[$pos])) {
            static::syntaxError($line, 'expected KEY=value');
        }

        $keyStart = $pos;
        $pos += strspn($source, static::KEY_CHARS, $pos);
        return substr($source, $keyStart, $pos - $keyStart);
    }

    private static function parseQuotedValue(string $source, int $length, int &$pos, int &$line, string $quote, string $key): string
    {
        $quoteLine = $line;
        $pos++;
        $value = '';

        while ($pos < $length) {
            $span = strcspn($source, $quote === "'" ? "'" : '\\"', $pos);
            if ($span > 0) {
                $chunk = substr($source, $pos, $span);
                $line += substr_count($chunk, "\n");
                $value .= $chunk;
                $pos += $span;
            }
            if ($pos >= $length) {
                break;
            }

            $char = $source[$pos];
            if ($char === $quote) {
                $pos++;
                return $value;
            }

            if ($quote === '"' && ($pos + 1) < $length) {
                $next = $source[$pos + 1];
                $value .= $next === '"' || $next === '\\' ? $next : '\\' . $next;
                if ($next === "\n") {
                    $line++;
                }
                $pos += 2;
                continue;
            }

            $value .= $char;
            $pos++;
        }

        static::syntaxError($quoteLine, "unterminated quoted value for `{$key}`");
    }

    private static function finishQuotedEntry(string $source, int $length, int &$pos, int $line, string $key): void
    {
        $valueEnd = $pos;
        static::skipHorizontalWhitespace($source, $length, $pos);

        if ($pos < $length && $source[$pos] === '#' && $pos > $valueEnd) {
            static::skipLine($source, $length, $pos);
            return;
        }
        if ($pos < $length && $source[$pos] !== "\n") {
            static::syntaxError($line, "unexpected text after `{$key}`");
        }
    }

    private static function parseUnquotedValue(string $source, int $length, int &$pos): string
    {
        $valueStart = $pos;
        $lineEnd = strpos($source, "\n", $pos);
        $lineEnd = $lineEnd === false ? $length : $lineEnd;
        $raw = substr($source, $valueStart, $lineEnd - $valueStart);
        $commentPos = null;

        if ($raw !== '' && $raw[0] === '#' && $valueStart > 0 && ($source[$valueStart - 1] === ' ' || $source[$valueStart - 1] === "\t")) {
            $commentPos = 0;
        } elseif (preg_match('/(?<=[ \t])#/', $raw, $comment, PREG_OFFSET_CAPTURE) === 1) {
            $commentPos = $comment[0][1];
        }

        $valueEnd = $commentPos === null ? $lineEnd : $valueStart + $commentPos;
        $pos = $lineEnd;
        return rtrim(substr($source, $valueStart, $valueEnd - $valueStart), " \t");
    }

    private static function isKeyStart(string $char): bool
    {
        return $char >= 'a' && $char <= 'z' || $char >= 'A' && $char <= 'Z' || $char === '_';
    }

    private static function syntaxError(int $line, string $message): never
    {
        throw new Ex("Invalid dotenv syntax on line {$line}: {$message}");
    }

    /**
     * Load the .env and add the values to the $_ENV
     *
     * The whole file is validated by parse() before any value is written,
     * so an invalid file leaves the environment untouched.
     *
     * Precedence is: process environment first, .env only fills the gaps.
     * With `$overwrite = false` (default) an already defined key is left
     * untouched; with `$overwrite = true` the .env value replaces what Kaly
     * sees via Env. Since Kaly never calls putenv(), overwriting only affects
     * the Env view (`$_ENV`): a third party calling `getenv()` directly keeps
     * seeing the original process value.
     *
     * @return array<string,string> Only the keys actually loaded
     * @throws Ex
     */
    public static function load(string $envFile, bool $overwrite = false): array
    {
        $env = [];
        foreach (static::parse($envFile) as $key => $value) {
            // The real environment wins: a key already defined (even
            // explicitly set to null in $_ENV, or only visible via getenv)
            // is skipped unless overwrite is requested.
            if (!$overwrite && static::has($key)) {
                continue;
            }

            // Store in $_ENV as string
            $_ENV[$key] = $value;
            $env[$key] = $value;
        }
        return $env;
    }

    /**
     * Get typed value of an environment variable.
     *
     * @param string|bool|int|null $default Returned when the value is missing, null or empty
     * @return mixed The typed value or $default
     */
    public static function get(string $key, string|bool|int|null $default = null): mixed
    {
        // array_key_exists (not ?? / isset) so that an explicit null in
        // $_ENV stays "defined" and does not fall through to getenv().
        if (array_key_exists($key, $_ENV)) {
            $v = $_ENV[$key];
        } else {
            $v = getenv($key);
            if ($v === false) {
                $v = $default;
            }
        }
        if (!is_string($v)) {
            // It is already typed (eg: if you set manually $_ENV['some_value'] = true)
            return $v;
        }
        // Convert null or empty values to default
        return match (strtolower($v)) {
            'null' => $default,
            '' => $default,
            default => $v,
        };
    }

    /**
     * Return all environment values.
     *
     * Process values (via getenv) are merged first so that $_ENV — where
     * Kaly stores .env entries and Env::set() values — intentionally wins.
     *
     * @return array<string,mixed>
     */
    public static function getAll(): array
    {
        $process = getenv();
        if (!is_array($process)) {
            $process = [];
        }
        /** @var array<string,mixed> $merged */
        $merged = array_replace($process, $_ENV);
        return $merged;
    }

    /**
     * Check value of an environment variable exists.
     *
     * An explicit null in $_ENV counts as defined, mirroring load().
     */
    public static function has(string $key): bool
    {
        return array_key_exists($key, $_ENV) || getenv($key) !== false;
    }

    /**
     * Set value of an environment variable as string.
     */
    public static function set(string $key, string $value): void
    {
        $_ENV[$key] = $value;
    }

    /**
     * Get `string` value of an environment variable.
     * Empty or null values are converted to '' or set default
     *
     * @throws Ex
     */
    public static function getString(string $key, string $default = ''): string
    {
        $value = static::get($key) ?? $default;
        if (!is_string($value)) {
            throw new Ex("Env variable `{$key}` is not a string");
        }
        return $value;
    }

    /**
     * Get `int` value of an environment variable.
     * Empty or null values are converted to 0 or set default
     *
     * @throws Ex
     */
    public static function getInt(string $key, int $default = 0): int
    {
        $value = static::get($key) ?? $default;
        if (!is_int($value)) {
            if (is_numeric($value)) {
                $value = intval($value);
            } else {
                throw new Ex("Env variable `{$key}` is not a int");
            }
        }
        return $value;
    }

    /**
     * Get `float` value of an environment variable.
     * Empty or null values are converted to 0 or set default
     *
     * @throws Ex
     */
    public static function getFloat(string $key, float $default = 0): float
    {
        $value = static::get($key) ?? $default;
        if (!is_float($value)) {
            if (is_numeric($value)) {
                $value = floatval($value);
            } else {
                throw new Ex("Env variable `{$key}` is not a float");
            }
        }
        return $value;
    }

    /**
     * Get `array` value of an environment variable.
     * Empty or null values are converted to an empty array
     *
     * Each segment is trimmed and empty segments are dropped.
     *
     * @param array<mixed> $default
     * @return array<mixed>
     * @throws Ex
     */
    public static function getArray(string $key, array $default = [], string $separator = ';'): array
    {
        $value = static::get($key) ?? $default;
        if (is_string($value)) {
            if ($separator === '') {
                throw new Ex("Env variable `{$key}` is not an array");
            }
            return Lists::split($value, $separator);
        }
        if (!is_array($value)) {
            throw new Ex("Env variable `{$key}` is not an array");
        }
        return $value;
    }

    /**
     * Get `list<string>` value of an environment variable.
     * Empty or null values fall back to $default
     *
     * Each segment is trimmed and empty segments are dropped, so
     * `'fr, ,en'` gives `['fr', 'en']`.
     *
     * @param list<string> $default
     * @return list<string>
     * @throws Ex
     */
    public static function getList(string $key, array $default = [], string $separator = ','): array
    {
        $value = static::get($key) ?? $default;
        if (is_string($value)) {
            if ($separator === '') {
                throw new Ex("Env variable `{$key}` is not an array");
            }
            return Lists::split($value, $separator);
        }
        if (!is_array($value)) {
            throw new Ex("Env variable `{$key}` is not an array");
        }
        /** @var list<string> $value */
        return array_values($value);
    }

    /**
     * Get `bool` value of an environment variable.
     * Empty or null values are converted to false or set default
     *
     * @throws Ex
     */
    public static function getBool(string $key, bool $default = false): bool
    {
        $value = static::get($key) ?? $default;
        if (is_string($value)) {
            $value = match (strtolower($value)) {
                '1' => true,
                'true' => true,
                '0' => false,
                'false' => false,
                default => $value,
            };
        }
        if (!is_bool($value)) {
            throw new Ex("Env variable `{$key}` is not a bool");
        }
        return $value;
    }
}
