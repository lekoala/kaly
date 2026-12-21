<?php

declare(strict_types=1);

namespace Kaly\Core;

use Kaly\Http\Session\CookieSessionInterface;
use Kaly\Mago\Attribute\RestrictedTo;
use Kaly\Router\Route;
use Kaly\Router\RouterInterface;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * The framework-controlled specialization of the request context.
 *
 * The object application code receives is exactly this object, but typed as
 * HttpContext. Keeping the cycle operations on this internal subtype preserves
 * one source of truth: no state is copied and the application type exposes no
 * pipeline mutation surface.
 *
 * @internal Created and piloted by Kernel, RoutingHandler and the middleware runners
 */
final class HttpCycle extends HttpContext
{
    /**
     * Return the framework cycle attached to a request, creating a bare one
     * for a standalone pipeline step. A base context cannot be piloted: the
     * framework pipeline must create the cycle.
     */
    public static function forRequest(ServerRequestInterface $request): self
    {
        $ctx = HttpContext::tryFrom($request);

        return $ctx === null ? new self($request) : self::of($ctx);
    }

    public static function of(HttpContext $ctx): self
    {
        if (!$ctx instanceof self) {
            throw new LogicException('HTTP context was created outside the framework cycle');
        }

        return $ctx;
    }

    /**
     * Attach this context to a request and remember it as the current one.
     *
     * Rebinding matters because a third party middleware is free to hand over
     * a brand new request object: the pipeline reattaches the context so that
     * the cycle is never lost. The request handed to a middleware is always
     * the truth; this simply keeps the context in sync with it.
     */
    public function bind(ServerRequestInterface $request): ServerRequestInterface
    {
        if ($request->getAttribute(self::ATTRIBUTE) !== $this) {
            $request = $request->withAttribute(self::ATTRIBUTE, $this);
        }
        $this->request = $request;

        return $request;
    }

    public function useRoute(Route $route): void
    {
        $this->resolvedRoute = $route;
    }

    public function useRouter(RouterInterface $router): void
    {
        $this->router = $router;
    }

    public function complete(ResponseInterface $response): void
    {
        $this->completedResponse = $response;
    }

    /**
     * Called once by the kernel on the final response, after the outgoing
     * phase. Committing last keeps a session or a cookie set before an
     * outgoing failure from being lost.
     */
    #[RestrictedTo(Kernel::class)]
    public function commit(ResponseInterface $response): ResponseInterface
    {
        if ($this->session !== null && $this->sessionProvider !== null) {
            $response = $this->sessionProvider->commit($this->session, $this->request, $response);
        }
        if ($this->resolvedCookies !== null) {
            $response = $this->resolvedCookies->addToResponse($response);
        }

        return $response;
    }

    /**
     * Release storage after the entire cycle, including terminate hooks and
     * exceptional exits.
     */
    #[RestrictedTo(Kernel::class)]
    public function closeSession(): void
    {
        if ($this->session instanceof CookieSessionInterface) {
            $this->session->close();
        }
    }

    /**
     * @param class-string $class
     */
    public function markMiddleware(string $class): void
    {
        $this->middlewares[] = $class;
    }

    public function addCallbackError(Throwable $ex): void
    {
        $this->callbackErrors[] = $ex;
    }
}
