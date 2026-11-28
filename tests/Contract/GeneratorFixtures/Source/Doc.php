<?php

declare(strict_types=1);

namespace Kaly\Tests\Contract\GeneratorFixtures\Source;

/**
 * @template T of object
 * @implements \IteratorAggregate<int, T>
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
}
