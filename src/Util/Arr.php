<?php

declare(strict_types=1);

namespace Kaly\Util;

use Kaly\Ex;

/**
 * Array helpers used by the framework and its consumers.
 *
 * Reference implementations: nette/utils Arrays, yiisoft/arrays ArrayHelper.
 *
 * @link https://github.com/nette/utils/blob/master/src/Utils/Arrays.php
 * @link https://github.com/yiisoft/arrays/blob/master/src/ArrayHelper.php
 */
final class Arr
{
    /**
     * Merge two arrays, overwriting string keys instead of casting them to arrays.
     *
     * Unlike array_merge_recursive, scalar values are overwritten. Integer keys
     * are appended.
     *
     * @param array<array-key,mixed> $arr1 Base array
     * @param array<array-key,mixed> $arr2 Values to merge into $arr1
     * @param bool $deep Merge nested arrays recursively
     * @return array<array-key,mixed> The merged array. A deep merge of nested
     *         arrays widens the values, so callers that need a narrower shape
     *         narrow the result themselves.
     */
    public static function mergeDistinct(array $arr1, array $arr2, bool $deep = true): array
    {
        foreach ($arr2 as $k => $v) {
            // regular array values are appended
            if (is_int($k)) {
                $arr1[] = $v;
                continue;
            }
            // merge arrays together if possible
            if (isset($arr1[$k]) && is_array($arr1[$k]) && is_array($v)) {
                if ($deep) {
                    $arr1[$k] = self::mergeDistinct($arr1[$k], $v, $deep);
                } else {
                    $arr1[$k] = array_merge($arr1[$k], $v);
                }
            } else {
                // simply overwrite value
                $arr1[$k] = $v;
            }
        }
        return $arr1;
    }

    /**
     * Map with access to both key and value, preserving the keys.
     *
     * Unlike array_map, the callback receives ($key, $value).
     *
     * Example: Arr::mapAssoc(fn($key, $value) => [$key => $value], $items)
     *
     * @param callable $callback Receives ($key, $value)
     * @param array<mixed> $array Input array
     * @return array<mixed>
     */
    public static function mapAssoc(callable $callback, array $array): array
    {
        $result = [];
        foreach ($array as $key => $value) {
            $result[$key] = $callback($key, $value);
        }
        return $result;
    }

    /**
     * Split a separated string into a trimmed, non-empty list.
     *
     * Each segment is trimmed and empty segments are dropped, so
     * `'a,,b'` and `'a, ,b'` both give `['a', 'b']`.
     *
     * @return list<string>
     */
    public static function splitList(string $value, string $separator = ','): array
    {
        if ($separator === '') {
            throw new Ex('Separator must not be empty');
        }
        if ($value === '') {
            return [];
        }
        $parts = array_map(trim(...), explode($separator, $value));
        return self::filterList($parts, static fn(string $part): bool => $part !== '');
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
     * @param callable(T): bool $predicate
     * @return list<T>
     */
    public static function filterList(array $values, callable $predicate): array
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
    public static function nonNullList(array $values): array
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
    public static function instancesOfList(array $values, string $type): array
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
    public static function uniqueList(array $values): array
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
