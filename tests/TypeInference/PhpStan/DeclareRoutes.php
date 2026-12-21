<?php

declare(strict_types=1);

namespace Kaly\Tests\TypeInference\PhpStan;

use Kaly\Router\Routes;

/**
 * Static-analysis fixture: never executed (no Test suffix), but analysed by
 * the direct PHPStan checks. Invokable objects are valid callables and must
 * remain accepted wherever the native signature accepts callable.
 */
final class DeclareRoutes
{
    public function __invoke(Routes $routes): void {}
}

function assertRouteGroupAcceptsInvokableDeclarations(Routes $routes): void
{
    $routes->group(new DeclareRoutes());
    $routes->group('/api', new DeclareRoutes());
}
