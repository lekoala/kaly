<?php

declare(strict_types=1);

namespace Kaly\Router;

/**
 * Optional capability: exposes the module identity behind a module namespace.
 *
 * RouterInterface stays neutral about how implementations compose modules;
 * consumers that need exact module metadata (rather than a conventional
 * namespace spelling) use this capability when the router provides it.
 */
interface ModuleNamespaceResolverInterface
{
    /**
     * The decamelized module id (`shop`) of a module namespace (`Shop` or a
     * custom one), null when the namespace is not registered.
     */
    public function moduleId(string $namespace): ?string;
}
