<?php

declare(strict_types=1);

namespace Kaly\Scaffold;

/**
 * @internal Scaffolding plumbing, not an application API
 */
final readonly class ScaffoldOperation
{
    public const CREATE = 'create';
    public const UPDATE = 'update';

    public function __construct(
        public string $action,
        public string $path,
        public string $content,
        public ?string $originalContent = null,
    ) {}
}
