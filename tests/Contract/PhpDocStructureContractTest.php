<?php

declare(strict_types=1);

namespace Kaly\Tests\Contract;

use Kaly\Core\Module;
use Kaly\Http\Cookie\CookiePolicy;
use Kaly\Http\Cookie\Cookies;
use Kaly\Router\ResolverInterface;
use Kaly\Router\Route;
use Kaly\Router\Router;
use Kaly\Router\RouteRequest;
use Kaly\Router\Routes;
use Kaly\Router\TrailingSlash;
use Kaly\Tests\Mocks\TestMiddleware;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;

/**
 * The documented PHPDoc structures must match the arrays applications
 * actually receive or persist.
 */
class PhpDocStructureContractTest extends TestCase
{
    public function testRouterDescriptionMatchesTheDocumentedAliases(): void
    {
        $module = new Module(__DIR__ . '/../modules/TestModule')
            ->namespace('ContractInspection')
            ->mount(['fr' => 'boutique', 'en' => 'shop'])
            ->localized()
            ->middleware(TestMiddleware::class)
            ->resolver(ContractInspectionResolver::class, priority: -10)
            ->routes(static function (Routes $routes): void {
                $routes
                    ->get(['fr' => '/article/{slug}', 'en' => '/article/{slug}'], [ContractInspectionController::class, 'show'])
                    ->name('article')
                    ->middleware(TestMiddleware::class)
                    ->priority(10);
            })
            ->claim(['fr' => '/actualites', 'en' => '/news'], static function (Routes $routes): void {
                $routes->get('/', [ContractInspectionController::class, 'index'])->name('index');
            });
        $description = new Router([$module], null, ['fr', 'en'], TrailingSlash::Remove, true)->describe();

        self::assertKeys(['defaultModule', 'locales', 'localePrefixes', 'trailingSlash', 'modules', 'claims'], $description);
        $this->assertTrue($description['defaultModule'] === null || is_string($description['defaultModule']));
        self::assertStringList($description['locales']);
        $this->assertIsBool($description['localePrefixes']);
        $this->assertIsString($description['trailingSlash']);
        $this->assertIsArray($description['modules']);
        $this->assertSame(['test-module'], array_keys($description['modules']));
        $describedModule = $description['modules']['test-module'];
        $this->assertIsArray($describedModule);
        self::assertDescribedModule($describedModule);

        $this->assertIsList($description['claims']);
        $this->assertNotEmpty($description['claims']);
        foreach ($description['claims'] as $claim) {
            $this->assertIsArray($claim);
            self::assertDescribedClaim($claim);
        }
    }

    public function testCookieParamsMatchTheDocumentedAlias(): void
    {
        $params = [
            'lifetime' => 3600,
            'path' => '/app',
            'domain' => 'example.test',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax',
            'partitioned' => true,
        ];
        $policy = new CookiePolicy(
            lifetime: $params['lifetime'],
            path: $params['path'],
            domain: $params['domain'],
            secure: $params['secure'],
            httpOnly: $params['httponly'],
            sameSite: $params['samesite'],
            partitioned: $params['partitioned'],
        );
        $this->assertSame($params, $policy->toArray());

        $cookies = new Cookies(new ServerRequest('GET', '/'), $policy);
        $cookies->setWithParams(key: 'session', value: 'value', params: $params);
        $this->assertSame($params, $cookies->getParams(key: 'session'));

        $partial = ['path' => '/shop', 'secure' => false];
        $cookies->setParams(key: 'theme', params: $partial);
        $this->assertSame($partial, $cookies->getParams(key: 'theme'));
        $this->assertNull($cookies->getParams(key: 'missing'));
    }

    /**
     * @param list<string> $expected
     * @param array<array-key, mixed> $value
     */
    private static function assertKeys(array $expected, array $value): void
    {
        $actual = array_keys($value);
        sort($expected);
        sort($actual);
        self::assertSame($expected, $actual);
    }

    private static function assertStringList(mixed $value): void
    {
        self::assertIsList($value);
        foreach ($value as $item) {
            self::assertIsString($item);
        }
    }

    /**
     * @param array<array-key, mixed> $module
     */
    private static function assertDescribedModule(array $module): void
    {
        self::assertKeys(['namespace', 'mount', 'localized', 'middlewares', 'resolvers'], $module);
        self::assertIsString($module['namespace']);
        self::assertIsArray($module['mount']);
        foreach ($module['mount'] as $locale => $segment) {
            self::assertIsString($locale);
            self::assertIsString($segment);
        }
        self::assertIsBool($module['localized']);
        self::assertStringList($module['middlewares']);
        self::assertIsList($module['resolvers']);
        self::assertNotEmpty($module['resolvers']);

        $types = [];
        foreach ($module['resolvers'] as $resolver) {
            self::assertIsArray($resolver);
            self::assertDescribedResolver($resolver);
            $types[] = $resolver['type'];
        }
        self::assertSame(['custom', 'table', 'convention'], $types);
    }

    /**
     * @param array<array-key, mixed> $resolver
     */
    private static function assertDescribedResolver(array $resolver): void
    {
        if (($resolver['type'] ?? null) === 'table') {
            self::assertKeys(['type', 'class', 'routes'], $resolver);
            self::assertSame('table', $resolver['type']);
            self::assertIsString($resolver['class']);
            self::assertIsList($resolver['routes']);
            self::assertNotEmpty($resolver['routes']);
            foreach ($resolver['routes'] as $route) {
                self::assertIsArray($route);
                self::assertDescribedRoute($route);
            }
            return;
        }

        self::assertKeys(['type', 'class'], $resolver);
        self::assertContains($resolver['type'], ['convention', 'custom']);
        self::assertIsString($resolver['class']);
    }

    /**
     * @param array<array-key, mixed> $route
     */
    private static function assertDescribedRoute(array $route): void
    {
        self::assertKeys(['path', 'locale', 'methods', 'name', 'controller', 'action', 'priority', 'middlewares'], $route);
        self::assertIsString($route['path']);
        self::assertTrue($route['locale'] === null || is_string($route['locale']));
        self::assertStringList($route['methods']);
        self::assertTrue($route['name'] === null || is_string($route['name']));
        self::assertIsString($route['controller']);
        self::assertIsString($route['action']);
        self::assertIsInt($route['priority']);
        self::assertStringList($route['middlewares']);
    }

    /**
     * @param array<array-key, mixed> $claim
     */
    private static function assertDescribedClaim(array $claim): void
    {
        self::assertKeys(['module', 'prefix', 'locale', 'routes'], $claim);
        self::assertIsString($claim['module']);
        self::assertIsString($claim['prefix']);
        self::assertTrue($claim['locale'] === null || is_string($claim['locale']));
        self::assertIsList($claim['routes']);
        self::assertNotEmpty($claim['routes']);
        foreach ($claim['routes'] as $route) {
            self::assertIsArray($route);
            self::assertDescribedRoute($route);
        }
    }
}

final class ContractInspectionController
{
    public function index(): string
    {
        return 'index';
    }

    public function show(string $slug): string
    {
        return $slug;
    }
}

final class ContractInspectionResolver implements ResolverInterface
{
    public function resolve(RouteRequest $request): ?Route
    {
        return null;
    }
}
