<?php

declare(strict_types=1);

namespace Kaly\Core;

use Kaly\Auth\Authentication;
use Kaly\Clock\SystemClock;
use Kaly\Debug\Profile;
use Kaly\Http\Cookie\CookiePolicy;
use Kaly\Http\Cookie\Cookies;
use Kaly\Http\Csp\Csp;
use Kaly\Http\RequestUtils;
use Kaly\Http\Session\SessionInterface;
use Kaly\Http\Session\SessionProviderInterface;
use Kaly\Mago\Attribute\Sealed;
use Kaly\Router\Route;
use Kaly\Router\RouterInterface;
use LogicException;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * The request scoped state of the application.
 *
 * PSR-7/15 remain the interop boundary, but what the HTTP cycle establishes
 * lives here instead of being probed from request attributes. There is a
 * single kaly request attribute, the context itself. The context is not a
 * generic application-state bag: domain state belongs in explicit services and
 * typed values.
 *
 * State is established once and read through strict accessors: behind the
 * routing step `route()`, `locale()` and the contextual `url()`/`urlFor()`
 * are guaranteed, and calling them too early is a programming error rather
 * than a null that contaminates every caller downstream.
 *
 * The framework specializes this object internally to pilot the cycle. This
 * type remains the application contract: middlewares, controllers and hooks
 * retrieve established state, while the pipeline owns its mutations. The class
 * is extensible only for that framework specialization, not as an application
 * extension point.
 */
#[Sealed(HttpCycle::class)]
class HttpContext
{
    /**
     * The one and only request attribute used by kaly
     */
    public const ATTRIBUTE = self::class;

    /** @internal */
    protected ?ResponseInterface $response = null;

    /** @internal */
    protected ?Route $route = null;

    /** @internal */
    protected ?RouterInterface $router = null;

    private ?string $locale = null;

    /** @internal */
    protected ?SessionInterface $session = null;

    /** @internal */
    protected ?Cookies $cookies = null;

    private ?Authentication $auth = null;

    private ?Csp $csp = null;

    private ?string $requestId = null;

    /**
     * Middlewares that actually entered the stack, in execution order.
     * This is diagnostic information: never use it to decide whether a piece
     * of state is available, read the accessors instead.
     *
     * @var list<class-string>
     *
     * @internal
     */
    protected array $middlewares = [];

    /**
     * Exceptions thrown by the callbacks themselves, kept for debugging
     *
     * @var list<Throwable>
     *
     * @internal
     */
    protected array $callbackErrors = [];

    /** @internal */
    protected ServerRequestInterface $request;

    /** @internal */
    protected readonly ?SessionProviderInterface $sessionProvider;

    private ?CookiePolicy $cookiePolicy;

    public function __construct(
        ServerRequestInterface $request,
        ?SessionProviderInterface $sessionProvider = null,
        ?CookiePolicy $cookiePolicy = null,
        private ?Profile $profile = null,
        private readonly ClockInterface $clock = new SystemClock(),
    ) {
        $this->request = $request;
        $this->sessionProvider = $sessionProvider;
        $this->cookiePolicy = $cookiePolicy;
    }

    /** Null when profiling is disabled; request duration is complete before terminate hooks. */
    public function profile(): ?Profile
    {
        return $this->profile;
    }

    /**
     * Get the context attached to a request. This is how a kaly middleware
     * gets access to the current cycle:
     *
     * ```php
     * $ctx = HttpContext::from($request);
     * ```
     */
    public static function from(ServerRequestInterface $request): self
    {
        $ctx = self::tryFrom($request);

        if ($ctx === null) {
            throw new LogicException('No HTTP context is attached to the request');
        }

        return $ctx;
    }

    /**
     * Same as from() but returns null instead of throwing
     */
    public static function tryFrom(ServerRequestInterface $request): ?self
    {
        $ctx = $request->getAttribute(self::ATTRIBUTE);

        return $ctx instanceof self ? $ctx : null;
    }

    /**
     * The current PSR-7 request. It is immutable: to change it, hand a new
     * request to the next handler and the pipeline will track it.
     */
    public function request(): ServerRequestInterface
    {
        return $this->request;
    }

    /**
     * The route matched by the routing handler.
     *
     * It is guaranteed while executing the routed request phase and the
     * dispatcher. It is not guaranteed in the outgoing phase, because outgoing
     * also receives responses produced before routing completed (an incoming
     * short-circuit or a routing 404): check hasRoute() first.
     */
    public function route(): Route
    {
        return $this->route ?? throw new LogicException('Request has not been routed yet');
    }

    public function hasRoute(): bool
    {
        return $this->route !== null;
    }

    /**
     * The url of a named route, generated for the locale of this request.
     *
     * @param array<string,mixed> $params Placeholders; the others become the query string
     */
    public function url(string $name, array $params = []): string
    {
        return $this->router()->url($name, $params, $this->locale());
    }

    /**
     * The conventional url of an action, generated for the locale of this request.
     *
     * @param string|array<mixed> $handler [Controller::class, 'action'], Controller::class or 'Controller::action'
     * @param array<array-key,mixed> $params Action arguments, in order
     */
    public function urlFor(string|array $handler, array $params = []): string
    {
        return $this->router()->urlFor($handler, $params, $this->locale());
    }

    private function router(): RouterInterface
    {
        return $this->router ?? throw new LogicException('Router has not been set on the context yet');
    }

    /**
     * The locale the request runs with.
     *
     * It is guaranteed while executing the routed request phase and the
     * dispatcher. It is not guaranteed in the outgoing phase, because outgoing
     * also receives responses produced before the locale was resolved: check
     * hasLocale() first.
     */
    public function locale(): string
    {
        return $this->locale ?? throw new LogicException('Locale has not been resolved yet');
    }

    public function hasLocale(): bool
    {
        return $this->locale !== null;
    }

    /**
     * Impose a locale. An incoming middleware can do this to override content
     * negotiation; a locale carried by the route still wins over it.
     */
    public function useLocale(string $locale): void
    {
        $this->locale = $locale;
    }

    /**
     * The final response of the request. It is only available once the cycle
     * is finalized, typically in an onTerminate() hook.
     */
    public function response(): ResponseInterface
    {
        return $this->response ?? throw new LogicException('Response is not available yet');
    }

    public function hasResponse(): bool
    {
        return $this->response !== null;
    }

    /**
     * The session of this request. The context owns it, so the same instance
     * is shared for the whole cycle.
     *
     * The session is created lazily and started on first access. The storage
     * comes from the session provider given at construction. The context does
     * not choose a session backend: the application injects a provider (the
     * native provider by default), or the caller may impose an externally
     * managed session with useSession(). A context without a provider cannot
     * create a session and says so.
     */
    public function session(): SessionInterface
    {
        return $this->session ??= $this->sessionProvider()->create($this->request);
    }

    /**
     * Impose a session storage for this request cycle.
     */
    public function useSession(SessionInterface $session): void
    {
        $this->session = $session;
    }

    /**
     * The cookies of this request. The context owns it, so the cookies
     * received are snapshotted once and changes accumulate over the cycle.
     */
    public function cookies(): Cookies
    {
        return $this->cookies ??= new Cookies($this->request, $this->cookiePolicy(), $this->clock);
    }

    /**
     * The identity established for this request. The context owns it, so the
     * same instance is shared for the whole cycle.
     */
    public function auth(): Authentication
    {
        return $this->auth ??= new Authentication();
    }

    /**
     * The Content Security Policy nonce of this response. The context owns
     * it, so templates and the outgoing CSP header share the same value for
     * the whole cycle. Nothing is generated until first use.
     */
    public function csp(): Csp
    {
        return $this->csp ??= new Csp();
    }

    /**
     * A random identifier of this HTTP cycle (32 hex characters), stable from
     * the first use to the terminate hooks, for logs and support reports. An
     * incoming `X-Request-Id` is client input and never becomes this value.
     * Expose it with the `RequestIdHeader` outgoing middleware.
     */
    public function requestId(): string
    {
        return $this->requestId ??= bin2hex(random_bytes(16));
    }

    private function sessionProvider(): SessionProviderInterface
    {
        return $this->sessionProvider ?? throw new LogicException('No session provider is configured');
    }

    private function cookiePolicy(): CookiePolicy
    {
        return $this->cookiePolicy ??= CookiePolicy::baseline();
    }

    /**
     * The client ip: REMOTE_ADDR, or the client the TrustedProxy middleware
     * resolved behind a trusted reverse proxy.
     */
    public function clientIp(): string
    {
        return RequestUtils::getIp($this->request);
    }

    /**
     * The middlewares that really ran, not the ones that were merely
     * registered or whose condition failed.
     *
     * @return list<class-string>
     */
    public function middlewares(): array
    {
        return $this->middlewares;
    }

    /**
     * @param class-string $class
     */
    public function hasMiddleware(string $class): bool
    {
        return in_array($class, $this->middlewares, true);
    }

    /**
     * @return list<Throwable>
     */
    public function callbackErrors(): array
    {
        return $this->callbackErrors;
    }
}
