<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Core\HttpContext;
use Kaly\Core\HttpCycle;
use Kaly\Router\Route;
use Kaly\Router\Router;
use Kaly\Router\Routes;
use Kaly\Router\TrailingSlash;
use Kaly\Router\UrlView;
use Kaly\Tests\Mocks\RouteHandlerFixture;
use Kaly\Tests\Support\HttpFactory;
use Nyholm\Psr7\Uri;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Urls generated in the request context: HttpContext::url()/urlFor() and the
 * $url render variable follow the locale of the request, while Router::url()
 * keeps its explicit locale for uses outside a request.
 */
class ContextualUrlsTest extends TestCase
{
    private function router(): Router
    {
        $module = (new \Kaly\Core\Module(__DIR__ . '/modules/MappedModule'))
            ->mount(['fr' => 'boutique', 'en' => 'shop'])
            ->localized()
            ->withoutConventionRouting()
            ->routes(function (Routes $routes): void {
                $routes
                    ->get(['fr' => '/article/{id}', 'en' => '/post/{id}'], [RouteHandlerFixture::class, 'show'])
                    ->where('id', '\d+')
                    ->name('item');
            });
        return new Router([$module], null, ['fr', 'en'], TrailingSlash::Add, true);
    }

    private function ctx(string $locale): HttpContext
    {
        $router = $this->router();
        $ctx = new HttpCycle(HttpFactory::createRequestFromGlobals()->withUri(new Uri('/')));
        $ctx->useRouter($router);
        $ctx->useLocale($locale);
        return $ctx;
    }

    public function testRouteIsImmutable(): void
    {
        $reflection = new ReflectionClass(Route::class);
        $this->assertTrue($reflection->isReadOnly());
        foreach (['definition', 'namespace', 'segments'] as $removed) {
            $this->assertFalse($reflection->hasProperty($removed), "Route::\${$removed} must be gone");
        }
        $this->assertFalse($reflection->hasMethod('toArray'), 'Route::toArray() must be gone');
    }

    public function testContextUrlsFollowTheRequestLocale(): void
    {
        $this->assertSame('/en/shop/post/7/', $this->ctx('en')->url('mapped-module:item', ['id' => 7]));
        $this->assertSame('/fr/boutique/article/7/', $this->ctx('fr')->url('mapped-module:item', ['id' => 7]));
    }

    public function testRouterUrlsKeepTheirExplicitLocaleOutsideARequest(): void
    {
        $router = $this->router();
        $this->assertSame('/fr/boutique/article/7/', $router->url('mapped-module:item', ['id' => 7]));
        $this->assertSame('/en/shop/post/7/', $router->url('mapped-module:item', ['id' => 7], 'en'));
    }

    public function testUrlViewForGeneratesConventionalUrlsWithTheRenderLocale(): void
    {
        require_once __DIR__ . '/modules/TestModule/src/Controller/IndexController.php';

        $module = (new \Kaly\Core\Module(__DIR__ . '/modules/LangModule'))
            ->namespace('TestModule')
            ->mount('lang-module')
            ->localized();
        $router = new Router([$module], null, ['fr', 'en'], TrailingSlash::Add, true);

        $url = new UrlView($router, 'fr');

        $this->assertSame('/fr/lang-module/', $url->for(['TestModule\Controller\IndexController', 'index']));
        $this->assertSame('/fr/lang-module/index/typed-int/7/', $url->for(['TestModule\Controller\IndexController', 'typedInt'], [7]));
    }
}
