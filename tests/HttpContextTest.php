<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Core\HttpContext;
use Kaly\Core\HttpCycle;
use Kaly\Http\Session\ArraySession;
use LogicException;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class HttpContextTest extends TestCase
{
    public function testFromThrowsWhenNoContextIsAttached(): void
    {
        $this->expectException(LogicException::class);
        HttpContext::from(new ServerRequest('GET', '/'));
    }

    public function testTryFromReturnsNullWhenNoContextIsAttached(): void
    {
        $this->assertNull(HttpContext::tryFrom(new ServerRequest('GET', '/')));
    }

    public function testClientIpFallsBackWhenTheServerReportsNothing(): void
    {
        $ctx = new HttpContext(new ServerRequest('GET', '/'));
        $this->assertSame('0.0.0.0', $ctx->clientIp());

        $ctx = new HttpContext(new ServerRequest('GET', '/', [], null, '1.1', ['REMOTE_ADDR' => '10.0.0.1']));
        $this->assertSame('10.0.0.1', $ctx->clientIp());
    }

    public function testRouteLocaleAndResponseAreStrictBeforeTheCycleEstablishesThem(): void
    {
        $ctx = new HttpContext(new ServerRequest('GET', '/'));

        $this->assertFalse($ctx->hasRoute());
        $this->assertFalse($ctx->hasLocale());
        $this->assertFalse($ctx->hasResponse());

        try {
            $ctx->route();
            $this->fail('route() must not be readable before routing');
        } catch (LogicException $e) {
            $this->assertStringContainsString('not been routed', $e->getMessage());
        }

        try {
            $ctx->locale();
            $this->fail('locale() must not be readable before routing');
        } catch (LogicException $e) {
            $this->assertStringContainsString('not been resolved', $e->getMessage());
        }

        try {
            $ctx->response();
            $this->fail('response() must not be readable before the cycle is over');
        } catch (LogicException $e) {
            $this->assertStringContainsString('not available', $e->getMessage());
        }
    }

    public function testLocaleAndSessionRemainApplicationOperations(): void
    {
        $ctx = new HttpContext(new ServerRequest('GET', '/'));
        $session = new ArraySession();

        $ctx->useLocale('fr');
        $ctx->useSession($session);

        $this->assertSame('fr', $ctx->locale());
        $this->assertSame($session, $ctx->session());
    }

    public function testCycleControlIsNotPartOfTheApplicationType(): void
    {
        $context = new ReflectionClass(HttpContext::class);
        $cycle = new ReflectionClass(HttpCycle::class);

        foreach (['bind', 'useRoute', 'useRouter', 'complete', 'commit', 'closeSession', 'markMiddleware', 'addCallbackError'] as $method) {
            $this->assertFalse($context->hasMethod($method), $method);
            $this->assertTrue($cycle->hasMethod($method), $method);
        }
        $this->assertTrue($cycle->isSubclassOf(HttpContext::class));
    }
}
