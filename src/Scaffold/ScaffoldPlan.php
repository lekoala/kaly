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
     * @param list<string> $nextSteps
     */
    public function __construct(
        public array $operations,
        public bool $refreshAutoload = true,
        public array $nextSteps = [],
    ) {}
}
