<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Closure;
use Kaly\Core\Kernel;
use Kaly\Http\ExceptionHandler;
use Kaly\Http\ExceptionHandlerInterface;
use LogicException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

class KernelCompositionTest extends TestCase
{
    public function testSuccessfulRequestDoesNotBuildTheExceptionHandler(): void
    {
        $builds = 0;
        $exceptionFactory = static function () use (&$builds): ExceptionHandlerInterface {
            $builds++;
            throw new LogicException('the exception handler factory must not run');
        };
        $kernel = new Kernel($this->handler(static fn(): ResponseInterface => new Response(200)), $exceptionFactory, new Psr17Factory());

        $response = $kernel->handle(new ServerRequest('GET', '/'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(0, $builds);
    }

    public function testAnErrorBuildsTheExceptionHandlerOnceNeeded(): void
    {
        $builds = 0;
        $psr17 = new Psr17Factory();
        $exceptionFactory = static function () use (&$builds, $psr17): ExceptionHandlerInterface {
            $builds++;
            return new ExceptionHandler($psr17, $psr17);
        };
        $kernel = new Kernel(
            $this->handler(static function (): ResponseInterface {
                throw new LogicException('failed');
            }),
            $exceptionFactory,
            $psr17,
        );

        $response = $kernel->handle(new ServerRequest('GET', '/'));

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame(1, $builds);
    }

    /**
     * @param Closure(ServerRequestInterface): ResponseInterface $produce
     */
    private function handler(Closure $produce): RequestHandlerInterface
    {
        return new class($produce) implements RequestHandlerInterface {
            /** @var Closure(ServerRequestInterface): ResponseInterface */
            private readonly Closure $produce;

            /**
             * @param Closure(ServerRequestInterface): ResponseInterface $produce
             */
            public function __construct(Closure $produce)
            {
                $this->produce = $produce;
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return ($this->produce)($request);
            }
        };
    }
}
