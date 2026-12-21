<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Closure;
use Error;
use Kaly\Auth\Authentication;
use Kaly\Core\HttpContext;
use Kaly\Core\HttpCycle;
use Kaly\Debug\Profile;
use Kaly\Http\Cookie\CookiePolicy;
use Kaly\Http\Cookie\Cookies;
use Kaly\Http\Csp\Csp;
use Kaly\Http\Session\ArraySession;
use Kaly\Router\Route;
use LogicException;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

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
        $this->assertSame('0.0.0.0', $ctx->clientIp);

        $ctx = new HttpContext(new ServerRequest('GET', '/', [], null, '1.1', ['REMOTE_ADDR' => '10.0.0.1']));
        $this->assertSame('10.0.0.1', $ctx->clientIp);
    }

    public function testRouteLocaleAndResponseAreStrictBeforeTheCycleEstablishesThem(): void
    {
        $ctx = new HttpContext(new ServerRequest('GET', '/'));

        $this->assertFalse($ctx->hasRoute());
        $this->assertFalse($ctx->hasLocale());
        $this->assertFalse($ctx->hasResponse());

        try {
            $unexpected = $ctx->route;
            $this->fail('route must not be readable before routing, got ' . get_debug_type($unexpected));
        } catch (LogicException $e) {
            $this->assertStringContainsString('not been routed', $e->getMessage());
        }

        try {
            $unexpected = $ctx->locale;
            $this->fail('locale must not be readable before routing, got ' . get_debug_type($unexpected));
        } catch (LogicException $e) {
            $this->assertStringContainsString('not been resolved', $e->getMessage());
        }

        try {
            $unexpected = $ctx->response;
            $this->fail('response must not be readable before the cycle is over, got ' . get_debug_type($unexpected));
        } catch (LogicException $e) {
            $this->assertStringContainsString('not available', $e->getMessage());
        }

        $this->assertLazyResourcesAreUninitialized($ctx);
    }

    public function testLocaleAndSessionRemainApplicationOperations(): void
    {
        $ctx = new HttpContext(new ServerRequest('GET', '/'));
        $session = new ArraySession();

        $ctx->useLocale('fr');
        $ctx->useSession($session);

        $this->assertSame('fr', $ctx->locale);
        $this->assertSame($session, $ctx->session());
    }

    public function testProfileIsAnImmutableProperty(): void
    {
        $profile = new Profile();
        $ctx = new HttpContext(new ServerRequest('GET', '/'), profile: $profile);

        $this->assertSame($profile, $ctx->profile);
        $this->assertNull(new HttpContext(new ServerRequest('GET', '/'))->profile);
    }

    public function testIssetRunsStrictHooksInsteadOfProbingAvailability(): void
    {
        $ctx = new HttpContext(new ServerRequest('GET', '/'));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Request has not been routed yet');

        $this->assertTrue(isset($ctx->route));
    }

    public function testPublicStateRefusesWritesAndIndirectMutations(): void
    {
        $ctx = new HttpContext(new ServerRequest('GET', '/'));

        $refused = [
            'request' => static function () use ($ctx): void {
                $ctx->request = new ServerRequest('GET', '/other');
            },
            'unset request' => static function () use ($ctx): void {
                unset($ctx->request);
            },
            'route' => static function () use ($ctx): void {
                $ctx->route = new Route(controller: self::class);
            },
            'locale' => static function () use ($ctx): void {
                $ctx->locale = 'fr';
            },
            'response' => static function () use ($ctx): void {
                $ctx->response = new Response();
            },
            'profile' => static function () use ($ctx): void {
                $ctx->profile = new Profile();
            },
            'cookies' => static function () use ($ctx): void {
                $ctx->cookies = new Cookies(new ServerRequest('GET', '/'), CookiePolicy::baseline());
            },
            'auth' => static function () use ($ctx): void {
                $ctx->auth = new Authentication();
            },
            'csp' => static function () use ($ctx): void {
                $ctx->csp = new Csp();
            },
            'requestId' => static function () use ($ctx): void {
                $ctx->requestId = 'fixed';
            },
            'clientIp' => static function () use ($ctx): void {
                $ctx->clientIp = '10.0.0.1';
            },
            'middlewares' => static function () use ($ctx): void {
                $ctx->middlewares = [];
            },
            'middlewares append' => static function () use ($ctx): void {
                $ctx->middlewares[] = self::class;
            },
            'middlewares reference' => static function () use ($ctx): void {
                $reference = &$ctx->middlewares;
                unset($reference);
            },
            'callbackErrors' => static function () use ($ctx): void {
                $ctx->callbackErrors = [];
            },
            'callbackErrors append' => static function () use ($ctx): void {
                $ctx->callbackErrors[] = new LogicException('refused');
            },
        ];

        foreach ($refused as $label => $write) {
            $this->assertWriteWasRefused($write, $label);
        }
    }

    public function testLazyResourcesAreNotMaterializedByConstructionOrDump(): void
    {
        $ctx = new HttpContext(new ServerRequest('GET', '/'));

        $this->assertLazyResourcesAreUninitialized($ctx);

        ob_start();
        var_dump($ctx);
        $dump = ob_get_clean();

        $this->assertIsString($dump);
        $this->assertStringNotContainsString('uninitialized', $dump);
        $this->assertLazyResourcesAreUninitialized($ctx);
    }

    public function testLazyResourcesAreMaterializedOnFirstReadAndMemoized(): void
    {
        $request = new ServerRequest('GET', '/');
        $ctx = new HttpContext($request);
        $other = new HttpContext($request);

        $auth = $ctx->auth;
        $this->assertTrue($this->lazyResourceIsInitialized($ctx, 'resolvedAuth'));
        $this->assertFalse($this->lazyResourceIsInitialized($ctx, 'resolvedCsp'));
        $this->assertFalse($this->lazyResourceIsInitialized($ctx, 'resolvedRequestId'));
        $this->assertFalse($this->lazyResourceIsInitialized($ctx, 'resolvedCookies'));
        $this->assertSame($auth, $ctx->auth);
        $this->assertNotSame($auth, $other->auth);

        $csp = $ctx->csp;
        $this->assertTrue($this->lazyResourceIsInitialized($ctx, 'resolvedCsp'));
        $this->assertSame($csp, $ctx->csp);
        $this->assertNotSame($csp, $other->csp);

        $requestId = $ctx->requestId;
        $this->assertTrue($this->lazyResourceIsInitialized($ctx, 'resolvedRequestId'));
        $this->assertSame($requestId, $ctx->requestId);
        $this->assertNotSame($requestId, $other->requestId);

        $cookies = $ctx->cookies;
        $this->assertTrue($this->lazyResourceIsInitialized($ctx, 'resolvedCookies'));
        $this->assertSame($cookies, $ctx->cookies);
        $this->assertNotSame($cookies, $other->cookies);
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

    private function assertWriteWasRefused(Closure $write, string $label): void
    {
        $refused = false;
        try {
            $write();
        } catch (Error) {
            $refused = true;
        }

        $this->assertTrue($refused, "Writing '{$label}' must be refused");
    }

    private function assertLazyResourcesAreUninitialized(HttpContext $ctx): void
    {
        foreach (['resolvedAuth', 'resolvedCsp', 'resolvedRequestId', 'resolvedCookies'] as $property) {
            $this->assertFalse($this->lazyResourceIsInitialized($ctx, $property), $property);
        }
    }

    private function lazyResourceIsInitialized(HttpContext $ctx, string $property): bool
    {
        return new ReflectionProperty(HttpContext::class, $property)->getValue($ctx) !== null;
    }
}
