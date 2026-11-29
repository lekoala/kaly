<?php

declare(strict_types=1);

namespace Kaly\Util;

/**
 * Merge native arrays and transform them using meaningful keys.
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
     * Example: Arr::mapAssoc(fn($key, $value) => "$key=$value", $items)
     *
     * @template K of array-key
     * @template T
     * @template U
     * @param callable(K, T):U $callback
     * @param array<K, T> $array
     * @return array<K, U>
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
     * Index values by the key selected for each value, in input order.
     * Keys that PHP normalizes to the same array key are duplicates.
     *
     * @template T
     * @template K of array-key
     * @param array<array-key, T> $values
     * @param callable(T):K $key
     * @return array<(K is int ? K : K|int), T>
     * @throws \Kaly\Ex If a key is invalid or occurs more than once
     */
    public static function indexBy(array $values, callable $key): array
    {
        $result = [];
        foreach ($values as $value) {
            $itemKey = $key($value);
            Assert::that(is_int($itemKey) || is_string($itemKey), 'Index keys must be integers or strings');
            Assert::that(!array_key_exists($itemKey, $result), 'Index keys must be unique');
            $result[$itemKey] = $value;
        }
        return $result;
    }

    /**
     * Group values by the key selected for each value.
     * Groups appear in order of first occurrence and values stay in input order.
     * Keys that PHP normalizes to the same array key share a group.
     *
     * @template T
     * @template K of array-key
     * @param array<array-key, T> $values
     * @param callable(T):K $key
     * @return array<(K is int ? K : K|int), list<T>>
     * @throws \Kaly\Ex If a key is invalid
     */
    public static function groupBy(array $values, callable $key): array
    {
        $groups = [];
        foreach ($values as $value) {
            $itemKey = $key($value);
            Assert::that(is_int($itemKey) || is_string($itemKey), 'Group keys must be integers or strings');
            $groups[$itemKey][] = $value;
        }
        return $groups;
    }
}
