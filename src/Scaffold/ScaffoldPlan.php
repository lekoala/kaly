<?php

declare(strict_types=1);

namespace Kaly\Scaffold;

/**
 * @internal Scaffolding plumbing, not an application API
 */
final readonly class ScaffoldPlan
{
    /**
     * @param list<ScaffoldOperation> $operations
     */
    public function __construct(
        public array $operations,
    ) {}

    public function updatesComposer(): bool
    {
        foreach ($this->operations as $operation) {
            if ($operation->path === 'composer.json') {
                return true;
            }
        }
        return false;
    }
}
