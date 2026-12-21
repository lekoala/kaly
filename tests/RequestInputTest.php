<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Core\App;
use Kaly\Core\ErrorHandler;
use Kaly\Core\HttpCycle;
use Kaly\Core\RequestDispatcher;
use Kaly\Core\RoutingHandler;
use Kaly\Core\ViewResponder;
use Kaly\Di\Container;
use Kaly\Di\Definitions;
use Kaly\Di\Injector;
use Kaly\Ex;
use Kaly\I18n\LocaleResolver;
use Kaly\I18n\Translator;
use Kaly\Router\Route;
use Kaly\Router\RouteNotFoundException;
use Kaly\Router\RouterInterface;
use Kaly\Router\TrailingSlash;
use Kaly\Tests\Mocks\SearchInput;
use Kaly\Tests\Support\HttpFactory;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Uri;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class RequestInputTest extends TestCase
{
    protected function tearDown(): void
    {
        ErrorHandler::restoreDefaults();
    }

    private function router(): RouterInterface
    {
        return App::create(__DIR__)->routing(TrailingSlash::Add, true)->boot()->container()->get(RouterInterface::class);
    }

    private function match(string $path): Route
    {
        return $this->router()->match((new Psr17Factory())->createServerRequest('GET', $path));
    }

    private function request(string $path, string $method = 'GET'): ResponseInterface
    {
        $app = (new App(__DIR__))
            ->routing(TrailingSlash::Add, true)
            ->debug(false);
        $app->boot();

        $request = HttpFactory::createRequestFromGlobals()->withUri(new Uri($path))->withMethod($method);
        parse_str($request->getUri()->getQuery(), $query);
        return $app->handle($request->withQueryParams($query));
    }

    public function testTrailingInputDoesNotConsumeASegment(): void
    {
        $response = $this->request('/test-module/input/search/?q=hello&page=2');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('hello:2', (string) $response->getBody());
    }

    public function testTrailingInputUsesItsDefaultsWhenNothingIsSent(): void
    {
        $response = $this->request('/test-module/input/search/');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(':1', (string) $response->getBody());
    }

    public function testASegmentIsStillMappedToAScalarParameter(): void
    {
        $response = $this->request('/test-module/input/edit/12/?q=hello');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('12:hello', (string) $response->getBody());
    }

    public function testAnOmittedOptionalParameterBeforeTheInputKeepsItsDefault(): void
    {
        // No segment for $page: its default is passed before the input
        $response = $this->request('/test-module/input/paged-search/?q=hello');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('1:hello', (string) $response->getBody());

        $response = $this->request('/test-module/input/paged-search/2/?q=hello');
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('2:hello', (string) $response->getBody());
    }

    public function testAnInvalidSegmentIsStillARoutingFailure(): void
    {
        // The route itself does not match: this is a 404, not a bad input
        $response = $this->request('/test-module/input/edit/abc/?q=hello');
        $this->assertSame(404, $response->getStatusCode());
    }

    public function testAnExtraSegmentIsRefusedEvenWithAnInput(): void
    {
        $this->expectException(RouteNotFoundException::class);
        $this->match('/test-module/input/search/extra/');
    }

    public function testTheRouteExposesTheInputClass(): void
    {
        $route = $this->match('/test-module/input/search/');
        $this->assertSame(SearchInput::class, $route->inputClass);
        // The input is not a route param
        $this->assertSame([], $route->params);

        $route = $this->match('/test-module/input/edit/12/');
        $this->assertSame(SearchInput::class, $route->inputClass);
        $this->assertSame([12], $route->params);
    }

    public function testAnActionWithoutAnInputHasNoInputClass(): void
    {
        $route = $this->match('/test-module/index/typed-int/12/');
        $this->assertNull($route->inputClass);
    }

    public function testAnInputThatIsNotTheLastParameterIsRefused(): void
    {
        $this->expectException(Ex::class);
        $this->expectExceptionMessage("must be the last parameter of action 'badOrder'");
        $this->match('/test-module/input/bad-order/12/');
    }

    public function testAServiceCannotBeAnActionParameter(): void
    {
        // This used to be silently resolved from the container
        $this->expectException(Ex::class);
        $this->expectExceptionMessage(
            'Move Psr\\Log\\LoggerInterface $logger to the constructor of TestModule\\Controller\\InputController'
            . ' because withService() accepts only route scalars and a trailing Kaly\\Http\\Input\\RequestInput',
        );
        $this->match('/test-module/input/with-service/');
    }

    public function testTheBuiltinObjectTypeCannotBeAnActionParameter(): void
    {
        $this->expectException(Ex::class);
        $this->expectExceptionMessage(
            "Parameter 'value' of action 'withObject' on 'TestModule\\Controller\\InputController' must be a route scalar"
            . ' or a trailing Kaly\\Http\\Input\\RequestInput',
        );
        $this->match('/test-module/input/with-object/');
    }

    /**
     * @return iterable<string,array{string,string}>
     */
    public static function invalidObjectSignatureUrls(): iterable
    {
        $message =
            'Move Kaly\\Core\\HttpContext $ctx to the constructor of TestModule\\Controller\\InputController because %s'
            . ' accepts only route scalars and a trailing Kaly\\Http\\Input\\RequestInput';

        yield 'without a segment' => [
            '/test-module/input/with-context/',
            sprintf($message, 'withContext()'),
        ];
        yield 'after a valid scalar' => [
            '/test-module/input/scalar-then-context/42/',
            sprintf($message, 'scalarThenContext()'),
        ];
        yield 'before an invalid scalar is consumed' => [
            '/test-module/input/scalar-then-context/oops/',
            sprintf($message, 'scalarThenContext()'),
        ];
    }

    #[DataProvider('invalidObjectSignatureUrls')]
    public function testObjectParametersAreDiagnosedBeforeSegmentsAreConsumed(string $path, string $message): void
    {
        $this->expectException(Ex::class);
        $this->expectExceptionMessage($message);
        $this->match($path);
    }

    /**
     * @return iterable<string,array{string,string}>
     */
    public static function ambiguousObjectSignatureUrls(): iterable
    {
        yield 'union of two inputs' => ['/test-module/input/with-ambiguous-input/', 'withAmbiguousInput'];
        yield 'union of two objects' => ['/test-module/input/with-union-object/', 'withUnionObject'];
        yield 'intersection' => ['/test-module/input/with-intersection/', 'withIntersection'];
        yield 'dnf union' => ['/test-module/input/with-dnf/', 'withDnf'];
    }

    #[DataProvider('ambiguousObjectSignatureUrls')]
    public function testAmbiguousObjectSignaturesDoNotPickAnInputArbitrarily(string $path, string $action): void
    {
        $this->expectException(Ex::class);
        $this->expectExceptionMessage(
            "of action '{$action}' on 'TestModule\\Controller\\InputController' must be a route scalar"
            . ' or a trailing Kaly\\Http\\Input\\RequestInput',
        );
        $this->match($path);
    }

    public function testAnInvalidActionSignatureIsExplainedInDebugOnly(): void
    {
        $response = $this->request('/test-module/input/with-context/');
        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringNotContainsString('Move Kaly\\Core\\HttpContext $ctx', (string) $response->getBody());

        $app = (new App(__DIR__))
            ->routing(TrailingSlash::Add, true)
            ->debug(true);
        $app->boot();
        $request = HttpFactory::createRequestFromGlobals()->withUri(new Uri('/test-module/input/with-context/'));
        $response = $app->handle($request);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString('Move Kaly\\Core\\HttpContext $ctx', (string) $response->getBody());
    }

    public function testAnInvalidActionSignatureStaysADeveloperErrorForAnotherMethod(): void
    {
        // No valid variant can consume the URL: there is no meaningful 405
        $response = $this->request('/test-module/input/with-context/', 'POST');

        $this->assertSame(500, $response->getStatusCode());
    }

    public function testAValidHttpVariantWinsA405OverAnInvalidSibling(): void
    {
        $this->assertSame(500, $this->request('/test-module/input/mixed/')->getStatusCode());
        $this->assertSame('mixed posted', (string) $this->request('/test-module/input/mixed/', 'POST')->getBody());

        // The invalid GET variant is not an Allow entry and does not mask POST
        $response = $this->request('/test-module/input/mixed/', 'PUT');

        $this->assertSame(405, $response->getStatusCode());
        $this->assertSame('POST', $response->getHeaderLine('Allow'));
    }

    public function testAnInputWithoutAMapperIsAnError(): void
    {
        $router = new class implements RouterInterface {
            public function match(ServerRequestInterface $request): Route
            {
                return new Route(
                    controller: \TestModule\Controller\InputController::class,
                    action: 'search',
                    inputClass: SearchInput::class,
                );
            }

            public function url(string $name, array $params = [], ?string $locale = null): string
            {
                return '';
            }

            public function urlFor(string|array $handler, array $params = [], ?string $locale = null): string
            {
                return '';
            }
        };

        $factory = new Psr17Factory();
        $dispatcher = new RequestDispatcher(
            new Injector(new Container(new Definitions())),
            static fn(): ViewResponder => new ViewResponder(new Translator('en'), $factory, $factory, $router),
            $factory,
            $factory,
        );
        $handler = new RoutingHandler($router, new LocaleResolver('en', ['en']), $dispatcher);

        $request = $factory->createServerRequest('GET', '/');
        $ctx = new HttpCycle($request);

        $this->expectException(Ex::class);
        $this->expectExceptionMessage('bind a Kaly\Http\Input\InputMapperInterface');
        $handler->handle($ctx->bind($request));
    }
}
