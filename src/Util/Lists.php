<?php

declare(strict_types=1);

namespace Kaly\Util;

use Kaly\Ex;

/**
 * Transform native arrays into zero-based lists.
 */
final class Lists
{
    /**
     * Split a separated string into a list of non-empty parts.
     *
     * Each segment is trimmed by default and empty segments are dropped, so
     * `'a,,b'` and `'a, ,b'` both give `['a', 'b']`. With `$trim` disabled,
     * whitespace inside segments is preserved and only empty strings are dropped.
     *
     * @return list<non-empty-string>
     */
    public static function split(string $value, string $separator = ',', bool $trim = true): array
    {
        if ($separator === '') {
            throw new Ex('Separator must not be empty');
        }

        $parts = explode($separator, $value);
        if ($trim) {
            $parts = array_map(trim(...), $parts);
        }

        return self::nonEmptyStrings($parts);
    }

    /**
     * Filter any array, returning a reindexed list.
     *
     * Unlike array_filter, keys are never preserved: the result is always
     * reindexed, so it still serializes as a JSON array instead of an object.
     * Associative inputs are accepted; their keys are discarded.
     *
     * @template T
     * @param array<array-key,T> $values
     * @param callable(T):bool $predicate
     * @return list<T>
     */
    public static function filter(array $values, callable $predicate): array
    {
        return array_values(array_filter($values, $predicate));
    }

    /**
     * Remove null values, returning a reindexed list.
     *
     * Only null is dropped: false, 0 and '' are values and stay. The
     * narrowing is explicit so static analyzers carry T through.
     *
     * @template T
     * @param array<array-key,T|null> $values
     * @return list<T>
     */
    public static function nonNull(array $values): array
    {
        $result = [];
        foreach ($values as $value) {
            if ($value !== null) {
                $result[] = $value;
            }
        }
        return $result;
    }

    /**
     * Remove empty strings, preserving whitespace and "0".
     *
     * @param array<array-key,string> $values
     * @return list<non-empty-string>
     */
    public static function nonEmptyStrings(array $values): array
    {
        $result = [];
        foreach ($values as $value) {
            if ($value !== '') {
                $result[] = $value;
            }
        }

        return $result;
    }

    /**
     * Keep instances of a class or interface, returning a reindexed list.
     *
     * Associative inputs are accepted; their keys are discarded and the
     * order is preserved. Matching subclasses are accepted.
     *
     * @template T of object
     * @param array<array-key,mixed> $values
     * @param class-string<T> $type
     * @return list<T>
     */
    public static function instancesOf(array $values, string $type): array
    {
        $result = [];
        foreach ($values as $value) {
            if ($value instanceof $type) {
                $result[] = $value;
            }
        }
        return $result;
    }

    /**
     * Return unique values using strict equality, preserving the order of
     * their first occurrence.
     *
     * The contract is limited to int, string and enum values: the types
     * applications use for identifiers and statuses. Distinct types never
     * compare equal, so 1 and '1' both stay. Unsupported values are rejected
     * even when PHP assertions are disabled.
     *
     * @template T of int|string|\UnitEnum
     * @param array<array-key,T> $values
     * @return list<T>
     */
    public static function unique(array $values): array
    {
        $seenInts = [];
        $seenStrings = [];
        $seenEnums = [];
        $result = [];
        foreach ($values as $value) {
            if (is_int($value)) {
                if (isset($seenInts[$value])) {
                    continue;
                }
                $seenInts[$value] = true;
            } elseif (is_string($value)) {
                $key = 's' . $value;
                if (isset($seenStrings[$key])) {
                    continue;
                }
                $seenStrings[$key] = true;
            } elseif ($value instanceof \UnitEnum) {
                $id = spl_object_id($value);
                if (isset($seenEnums[$id])) {
                    continue;
                }
                $seenEnums[$id] = true;
            } else {
                throw new Ex('Only int, string and enum values can be deduplicated');
            }
            $result[] = $value;
        }
        return $result;
    }
}
