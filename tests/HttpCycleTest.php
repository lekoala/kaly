<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Core\HttpContext;
use Kaly\Core\HttpCycle;
use Kaly\Http\Session\ArraySessionProvider;
use Kaly\Router\Route;
use Kaly\Tests\Mocks\DispatcherController;
use LogicException;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class HttpCycleTest extends TestCase
{
    public function testBindAttachesTheContextToTheRequest(): void
    {
        $request = new ServerRequest('GET', '/');
        $ctx = new HttpCycle($request);

        $bound = $ctx->bind($request);

        $this->assertSame($ctx, $bound->getAttribute(HttpContext::ATTRIBUTE));
        $this->assertSame($bound, $ctx->request, 'the context tracks the current request');
    }

    public function testBindIsIdempotent(): void
    {
        $ctx = new HttpCycle(new ServerRequest('GET', '/'));
        $first = $ctx->bind($ctx->request);
        $second = $ctx->bind($first);

        $this->assertSame($first, $second, 'rebinding the same request creates no new instance');
    }

    public function testBindCreatesTheCycleAndReusesTheContext(): void
    {
        $request = new ServerRequest('GET', '/');
        $ctx = new HttpCycle($request);
        $bound = $ctx->bind($request);

        $this->assertSame($ctx, HttpContext::from($bound));

        // A brand new request derived from the bound one keeps the same context
        $derived = $ctx->request->withAttribute('foo', 'bar');
        $rebound = $ctx->bind($derived);
        $this->assertSame($ctx, HttpContext::from($rebound));
        $this->assertSame('bar', $ctx->request->getAttribute('foo'));
    }

    public function testMiddlewaresAreTrackedInOrder(): void
    {
        $ctx = new HttpCycle(new ServerRequest('GET', '/'));
        $this->assertSame([], $ctx->middlewares);

        $ctx->markMiddleware(LogicException::class);
        $ctx->markMiddleware(RuntimeException::class);

        $this->assertSame([LogicException::class, RuntimeException::class], $ctx->middlewares);
        $this->assertTrue($ctx->hasMiddleware(RuntimeException::class));
        $this->assertFalse($ctx->hasMiddleware(self::class));
    }

    public function testCallbackErrorsAreCollected(): void
    {
        $ctx = new HttpCycle(new ServerRequest('GET', '/'));
        $this->assertSame([], $ctx->callbackErrors);

        $ex = new RuntimeException('broken callback');
        $ctx->addCallbackError($ex);

        $this->assertSame([$ex], $ctx->callbackErrors);
    }

    public function testEstablishedStateIsReadBack(): void
    {
        $ctx = new HttpCycle(new ServerRequest('GET', '/'));

        $route = new Route(controller: DispatcherController::class, module: 'Admin');
        $ctx->useRoute($route);
        $ctx->useLocale('fr');
        $ctx->complete(new Response(204));

        $this->assertSame($route, $ctx->route);
        $this->assertSame('fr', $ctx->locale);
        $this->assertSame(204, $ctx->response->getStatusCode());
    }

    public function testSessionAndCookiesAreOwnedAcrossRequestMutations(): void
    {
        $ctx = new HttpCycle(new ServerRequest('GET', '/'), new ArraySessionProvider());

        $session = $ctx->session();
        $cookies = $ctx->cookies;

        $ctx->bind($ctx->request->withAttribute('foo', 'bar'));

        $this->assertSame($session, $ctx->session());
        $this->assertSame($cookies, $ctx->cookies);
    }

    public function testRequestReplacementUpdatesDerivedIpButKeepsLazyIdentity(): void
    {
        $ctx = new HttpCycle(new ServerRequest('GET', '/', [], null, '1.1', ['REMOTE_ADDR' => '10.0.0.1']));
        $requestId = $ctx->requestId;
        $auth = $ctx->auth;

        $this->assertSame('10.0.0.1', $ctx->clientIp);

        $ctx->bind(new ServerRequest('GET', '/', [], null, '1.1', ['REMOTE_ADDR' => '10.0.0.2']));

        $this->assertSame('10.0.0.2', $ctx->clientIp);
        $this->assertSame($requestId, $ctx->requestId);
        $this->assertSame($auth, $ctx->auth);
    }

    public function testCookiesSnapshotTheRequestAtFirstAccess(): void
    {
        $first = new ServerRequest('GET', '/')->withCookieParams(['theme' => 'light']);
        $second = new ServerRequest('GET', '/')->withCookieParams(['theme' => 'dark']);
        $ctx = new HttpCycle($first);

        $ctx->bind($second);
        $cookies = $ctx->cookies;

        $this->assertSame('dark', $cookies->get('theme'));
        $ctx->bind(new ServerRequest('GET', '/')->withCookieParams(['theme' => 'other']));
        $this->assertSame($cookies, $ctx->cookies);
        $this->assertSame('dark', $ctx->cookies->get('theme'));
    }

    public function testABaseContextCannotBePiloted(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('created outside the framework cycle');

        HttpCycle::of(new HttpContext(new ServerRequest('GET', '/')));
    }
}
