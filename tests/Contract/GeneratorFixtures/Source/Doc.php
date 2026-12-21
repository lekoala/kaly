<?php

declare(strict_types=1);

namespace Kaly\Tests\Contract\GeneratorFixtures\Source;

use Closure;
use RuntimeException;

/**
 * @template T of object
 * @implements \IteratorAggregate<int, T>
 * @phpstan-type ItemList list<T>
 * @phpstan-type ItemShape array{
 *     id: int,
 *     label: string
 * }
 */
final class Doc implements \IteratorAggregate
{
    /**
     * @var list<T>
     */
    public array $items = [];

    /**
     * @param list<T> $items
     * @return list<T>
     */
    public function fill(array $items): array
    {
        $this->items = $items;
        return $items;
    }

    /**
     * @return \ArrayIterator<int, T>
     */
    public function getIterator(): \ArrayIterator
    {
        return new \ArrayIterator($this->items);
    }

    /**
     * @param ItemList $items
     * @param ItemShape $shape
     * @return ItemList
     */
    public function aliases(array $items, array $shape): array
    {
        return $items;
    }

    /**
     * @param Closure(RuntimeException, string):   void $hook
     * @param null|callable(string): int $predicate
     * @param array<string, Closure(int): string> $formatters
     * @return Closure(bool): string
     */
    public function callbacks(Closure $hook, ?callable $predicate = null, array $formatters = []): Closure
    {
        return static fn(bool $value): string => $value ? 'yes' : 'no';
    }
}
