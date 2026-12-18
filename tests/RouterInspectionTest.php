<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Core\App;
use Kaly\Core\ErrorHandler;
use Kaly\Core\Module;
use Kaly\Di\Definitions;
use Kaly\Ex;
use Kaly\Router\ConventionResolver;
use Kaly\Router\ResolverInterface;
use Kaly\Router\Route;
use Kaly\Router\Router;
use Kaly\Router\RouteRequest;
use Kaly\Router\RouterInterface;
use Kaly\Router\Routes;
use Kaly\Router\TableResolver;
use Kaly\Router\TrailingSlash;
use Kaly\Tests\Mocks\TestMiddleware;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

class RouterInspectionTest extends TestCase
{
    protected function tearDown(): void
    {
        ErrorHandler::restoreDefaults();
    }

    private function module(string $fixture = 'TestModule'): Module
    {
        return (new Module(__DIR__ . '/modules/' . $fixture))
            ->namespace('Inspection')
            ->mount('/');
    }

    public function testDescribeExposesTheEffectiveResolverOrderAndTheMergedTable(): void
    {
        $container = new InspectionContainer();
        $late = new InspectionLateResolver();
        $module = $this
            ->module()
            ->middleware(TestMiddleware::class)
            ->resolver(InspectionEarlyResolver::class, priority: -10)
            ->routes(static function (Routes $routes): void {
                $routes->get('/first', [InspectionController::class, 'first'])->name('first')->middleware(TestMiddleware::class);
            })
            ->resolver($late, priority: 10)
            ->routes(static function (Routes $routes): void {
                $routes->post('/second/{slug}', [InspectionController::class, 'second'])->name('second');
            });

        $router = new Router([$module], $container);
        $description = $router->describe();

        $this->assertSame('test-module', $description['defaultModule']);
        $this->assertSame([], $description['locales']);
        $this->assertFalse($description['localePrefixes']);
        $this->assertSame('preserve', $description['trailingSlash']);
        $this->assertSame(['*' => '/'], $description['modules']['test-module']['mount']);
        $this->assertSame('Inspection', $description['modules']['test-module']['namespace']);
        $this->assertSame([TestMiddleware::class], $description['modules']['test-module']['middlewares']);

        $resolvers = $description['modules']['test-module']['resolvers'];
        $this->assertSame(['custom', 'table', 'custom', 'convention'], array_column($resolvers, 'type'));
        $this->assertSame(InspectionEarlyResolver::class, $resolvers[0]['class']);
        $this->assertSame(TableResolver::class, $resolvers[1]['class']);
        $this->assertSame(InspectionLateResolver::class, $resolvers[2]['class']);
        $this->assertSame(ConventionResolver::class, $resolvers[3]['class']);
        $this->assertSame(0, $container->gets, 'describe() must not resolve a class-named custom resolver');
        $this->assertSame(0, $late->resolutions, 'describe() must not execute a custom resolver');

        $routes = $resolvers[1]['routes'] ?? [];
        $this->assertCount(2, $routes);
        $this->assertSame('/first', $routes[0]['path']);
        $this->assertSame(['GET'], $routes[0]['methods']);
        $this->assertSame('first', $routes[0]['name']);
        $this->assertSame(InspectionController::class, $routes[0]['controller']);
        $this->assertSame('first', $routes[0]['action']);
        $this->assertSame([TestMiddleware::class], $routes[0]['middlewares']);
        $this->assertSame('/second/{slug}', $routes[1]['path']);
        $this->assertSame(['POST'], $routes[1]['methods']);

        $json = json_encode($description, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $this->assertIsString($json);
        $this->assertSame($description, $router->describe());
    }

    public function testDescribeKeepsLocalizedMountsAndRoutePathsSeparate(): void
    {
        $module = $this
            ->module()
            ->mount(['fr' => 'accueil', 'en' => 'home'])
            ->localized()
            ->withoutConventionRouting()
            ->routes(static function (Routes $routes): void {
                $routes->get(['fr' => '/premier', 'en' => '/first'], [InspectionController::class, 'first'])->name('first');
            });
        $router = new Router([$module], null, ['fr', 'en'], TrailingSlash::Remove, true);

        $description = $router->describe();
        $described = $description['modules']['test-module'];

        $this->assertSame(['fr' => 'accueil', 'en' => 'home'], $described['mount']);
        $this->assertTrue($described['localized']);
        $this->assertSame(['fr', 'en'], $description['locales']);
        $this->assertTrue($description['localePrefixes']);
        $this->assertSame('remove', $description['trailingSlash']);
        $this->assertCount(1, $described['resolvers']);
        $this->assertSame('table', $described['resolvers'][0]['type']);
        $firstRoutes = $described['resolvers'][0]['routes'] ?? [];
        $this->assertSame('/premier', $firstRoutes[0]['path']);
        $this->assertSame('fr', $firstRoutes[0]['locale']);
        $this->assertSame('/first', $firstRoutes[1]['path']);
        $this->assertSame('en', $firstRoutes[1]['locale']);
    }

    public function testDescribeListsClaimsLongestPrefixFirst(): void
    {
        $module = $this
            ->module()
            ->claim('/shop', static function (Routes $routes): void {
                $routes->get('/{slug}', [InspectionController::class, 'second'])->name('shop');
            })
            ->claim('/shop/deals', static function (Routes $routes): void {
                $routes->get('/', [InspectionController::class, 'first'])->name('deals');
            });
        $router = new Router([$module]);

        $claims = $router->describe()['claims'];

        $this->assertCount(2, $claims);
        $this->assertSame('/shop/deals', $claims[0]['prefix']);
        $this->assertSame('/shop', $claims[1]['prefix']);
        $this->assertSame('test-module', $claims[0]['module']);
        $this->assertNull($claims[0]['locale']);
        $this->assertSame('/', $claims[0]['routes'][0]['path']);
        $this->assertSame('deals', $claims[0]['routes'][0]['name']);
    }

    public function testDescribeFiltersLocalizedClaimRoutesByTheClaimLocale(): void
    {
        $module = $this
            ->module()
            ->localized()
            ->claim(['fr' => '/actualites', 'en' => '/news'], static function (Routes $routes): void {
                $routes->get(['fr' => '/article/{slug}', 'en' => '/article/{slug}'], [InspectionController::class, 'second'])->name(
                    'article',
                );
                $routes->get('/', [InspectionController::class, 'first'])->name('index');
            });
        $router = new Router([$module], null, ['fr', 'en'], TrailingSlash::Preserve, true);

        $claims = [];
        foreach ($router->describe()['claims'] as $claim) {
            $claims[$claim['prefix']] = $claim;
        }

        $frPaths = array_column($claims['/actualites']['routes'], 'path', 'locale');
        $enPaths = array_column($claims['/news']['routes'], 'path', 'locale');

        $this->assertCount(2, $claims['/actualites']['routes']);
        $this->assertCount(2, $claims['/news']['routes']);
        $this->assertSame('/article/{slug}', $frPaths['fr']);
        $this->assertSame('/', $frPaths['']);
        $this->assertArrayNotHasKey('en', $frPaths);
        $this->assertSame('/article/{slug}', $enPaths['en']);
        $this->assertSame('/', $enPaths['']);
        $this->assertArrayNotHasKey('fr', $enPaths);
    }

    public function testAnAnonymousResolverHasAStableSerializableName(): void
    {
        $resolver = new class implements ResolverInterface {
            public function resolve(RouteRequest $request): ?Route
            {
                return null;
            }
        };
        $module = $this->module()->resolver($resolver);

        $class = (new Router([$module]))->describe()['modules']['test-module']['resolvers'][0]['class'];

        $this->assertStringStartsWith('anonymous class (', $class);
        $this->assertStringNotContainsString("\0", $class);
        $this->assertIsString(json_encode(['class' => $class]));
    }

    public function testCompileIsExplicitAndIdempotentAfterSuccess(): void
    {
        $declarations = 0;
        $module = $this->module()->routes(static function (Routes $routes) use (&$declarations): void {
            $declarations++;
            $routes->get('/first', [InspectionController::class, 'first']);
        });
        $router = new Router([$module]);

        $this->assertSame(0, $declarations, 'construction must stay lazy');
        $router->compile();
        $this->assertSame(1, $declarations);
        $router->compile();
        $this->assertSame(1, $declarations);
    }

    public function testCompileCoversATableResolverRegisteredAsACustomResolver(): void
    {
        $declarations = 0;
        $table = new TableResolver(static function (Routes $routes) use (&$declarations): void {
            $declarations++;
            $routes->get('/direct', [InspectionController::class, 'first']);
        });
        $module = $this->module()->resolver($table);
        $router = new Router([$module]);

        $router->compile();
        $router->compile();

        $this->assertSame(1, $declarations);
    }

    public function testCompileDoesNotExecuteDynamicResolvers(): void
    {
        $resolver = new InspectionLateResolver();
        $module = $this->module()->resolver($resolver);
        $router = new Router([$module]);

        $router->compile();

        $this->assertSame(0, $resolver->resolutions);
    }

    public function testCompileDoesNotResolveClassNamedCustomResolvers(): void
    {
        $container = new InspectionContainer();
        $module = $this->module()->resolver(InspectionEarlyResolver::class);
        $router = new Router([$module], $container);

        $router->compile();

        $this->assertSame(0, $container->gets);
    }

    public function testCompileFailsOnAnInvalidTableOfAnUnusedModule(): void
    {
        $valid = $this->module();
        $invalid = (new Module(__DIR__ . '/modules/MappedModule'))
            ->namespace('InspectionOther')
            ->routes(static function (Routes $routes): void {
                $routes->get('/missing', [InspectionController::class, 'missing']);
            });
        $router = new Router([$valid, $invalid]);

        $this->expectException(Ex::class);
        $this->expectExceptionMessage('does not exist');
        $router->compile();
    }

    public function testCompileFailsOnAnInvalidClaim(): void
    {
        $module = $this->module()->claim('/invalid', static function (Routes $routes): void {
            $routes->get('/missing', [InspectionController::class, 'missing']);
        });
        $router = new Router([$module]);

        $this->expectException(Ex::class);
        $this->expectExceptionMessage('does not exist');
        $router->compile();
    }

    public function testCompilationThenMatchingAndInspectionReuseTheCompiledTable(): void
    {
        $declarations = 0;
        $module = $this->module()->routes(static function (Routes $routes) use (&$declarations): void {
            $declarations++;
            $routes->get('/hello/{slug}', [InspectionController::class, 'second'])->name('hello');
        });
        $router = new Router([$module]);

        $router->compile();
        $route = $router->match(new ServerRequest('GET', '/hello/world'));
        $router->describe();
        $router->compile();

        $this->assertSame(InspectionController::class, $route->controller);
        $this->assertSame('second', $route->action);
        $this->assertSame(['world'], $route->params);
        $this->assertSame(1, $declarations);
    }

    public function testTheApplicationRouterCanBeInspectedFromTheBootedContainer(): void
    {
        $app = App::create(__DIR__ . '/data/apps/routing', false)
            ->locales(['fr', 'en'])
            ->routing(TrailingSlash::Add, true)
            ->boot();
        $router = $app->container()->get(RouterInterface::class);

        $this->assertInstanceOf(Router::class, $router);
        $this->assertSame($router, $app->container()->get(Router::class));
        $description = $router->describe();

        $this->assertSame('app', $description['defaultModule']);
        $this->assertSame(['fr', 'en'], $description['locales']);
        $this->assertTrue($description['localePrefixes']);
        $this->assertSame('add', $description['trailingSlash']);
        $this->assertSame(['*' => '/'], $description['modules']['app']['mount']);
        $this->assertSame('App', $description['modules']['app']['namespace']);
        $this->assertSame([], $description['modules']['app']['middlewares']);
        $this->assertSame(['table', 'custom', 'convention'], array_column($description['modules']['app']['resolvers'], 'type'));
        $this->assertSame('App\\PageResolver', $description['modules']['app']['resolvers'][1]['class']);
        $this->assertSame('/actualites', $description['claims'][0]['prefix']);
        $this->assertCount(1, $description['claims'][0]['routes']);
        $this->assertNull($description['claims'][0]['routes'][0]['locale']);
    }

    public function testAConfigureHookCanRegisterItsOwnConcreteRouterService(): void
    {
        $own = new Router([]);
        $app = App::create(__DIR__ . '/data/apps/routing', false)
            ->locales(['fr', 'en'])
            ->routing(TrailingSlash::Add, true)
            ->configure(static function (Definitions $definitions) use ($own): void {
                $definitions->instance(Router::class, $own);
            })
            ->boot();

        // An application-owned Router::class service wins over the diagnostic
        // alias, exactly as it did before the alias existed
        $this->assertSame($own, $app->container()->get(Router::class));
        $this->assertNotSame($own, $app->container()->get(RouterInterface::class));
    }

    public function testConcreteRouterConfigurationWithoutAServiceDoesNotBlockBoot(): void
    {
        $app = App::create(__DIR__ . '/data/apps/routing', false)
            ->locales(['fr', 'en'])
            ->routing(TrailingSlash::Add, true)
            ->configure(static function (Definitions $definitions): void {
                $definitions->parameter(Router::class, 'modules', []);
                $definitions->callback(Router::class, static fn(Router $router): Router => $router);
            })
            ->boot();

        // The id carries configuration, so no alias occupies it; the interface
        // still resolves the default router
        $this->assertInstanceOf(Router::class, $app->container()->get(RouterInterface::class));
    }
}

final class InspectionController
{
    public function first(): string
    {
        return 'first';
    }

    public function second(string $slug): string
    {
        return $slug;
    }
}

final class InspectionEarlyResolver implements ResolverInterface
{
    public function resolve(RouteRequest $request): ?Route
    {
        return null;
    }
}

final class InspectionLateResolver implements ResolverInterface
{
    public int $resolutions = 0;

    public function resolve(RouteRequest $request): ?Route
    {
        $this->resolutions++;
        return null;
    }
}

final class InspectionContainer implements ContainerInterface
{
    public int $gets = 0;

    public function get(string $id): mixed
    {
        $this->gets++;
        return new InspectionEarlyResolver();
    }

    public function has(string $id): bool
    {
        return true;
    }
}
