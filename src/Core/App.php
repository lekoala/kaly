<?php

declare(strict_types=1);

namespace Kaly\Core;

use Closure;
use InvalidArgumentException;
use Kaly\Asset\AssetPublisher;
use Kaly\Asset\Assets;
use Kaly\Asset\AssetsInterface;
use Kaly\Asset\AssetSources;
use Kaly\Clock\SystemClock;
use Kaly\Core\Middleware\Band;
use Kaly\Core\Middleware\OutgoingRunner;
use Kaly\Core\Middleware\Registry;
use Kaly\Core\Middleware\RouteRunner;
use Kaly\Core\Middleware\Runner;
use Kaly\Crypto\Secret;
use Kaly\Di\Container;
use Kaly\Di\DefinitionException;
use Kaly\Di\Definitions;
use Kaly\Ex;
use Kaly\Http\Cookie\CookiePolicy;
use Kaly\Http\DebugPageInterface;
use Kaly\Http\ErrorPageInterface;
use Kaly\Http\ExceptionHandler;
use Kaly\Http\ExceptionHandlerInterface;
use Kaly\Http\Input\InputMapper;
use Kaly\Http\Input\InputMapperInterface;
use Kaly\Http\Middleware\FileServer;
use Kaly\Http\Psr17Discovery;
use Kaly\Http\ResponseEmitter;
use Kaly\Http\ResponseEmitterInterface;
use Kaly\Http\ServerRequestFromGlobals;
use Kaly\Http\Session\NativePhpSessionProvider;
use Kaly\Http\Session\SessionProviderInterface;
use Kaly\I18n\Locale;
use Kaly\I18n\LocaleResolver;
use Kaly\I18n\Translator;
use Kaly\I18n\TranslatorInterface;
use Kaly\Log\FileLogger;
use Kaly\Router\Router;
use Kaly\Router\RouterInterface;
use Kaly\Router\TrailingSlash;
use Kaly\Tpl\ViewEngine;
use Kaly\Util\Env;
use Kaly\Util\Fs;
use Kaly\Util\Json;
use Kaly\View\Adapter\KalyTplRenderer;
use Kaly\View\RendererInterface;
use LogicException;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UploadedFileFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * A kaly application.
 *
 * ```php
 * // public/index.php
 * require __DIR__ . '/../vendor/autoload.php';
 *
 * Kaly\Core\App::create(dirname(__DIR__))->run();
 * ```
 *
 * The app owns the lifecycle (env, modules, container, boot); the request
 * cycle is delegated to a stateless Kernel, so a booted app can handle many
 * requests (workers, Fibers). Configuration happens before boot, through
 * typed hooks and the middleware registry:
 *
 * ```php
 * $app = App::create(__DIR__)
 *     ->configure(fn(Definitions $di) => $di->rebind(ClockInterface::class, new SystemClock('UTC')))
 *     ->onError(fn(Throwable $e, HttpContext $ctx) => $sentry->capture($e));
 * $app->middleware()->routed(Authenticate::class);
 * ```
 */
final class App implements RequestHandlerInterface
{
    // Named entries in di
    public const DEBUG_LOGGER = 'debugLogger';
    // Env params
    public const IGNORE_DOT_ENV = 'IGNORE_DOT_ENV';
    public const ENV_DEBUG = 'APP_DEBUG';
    public const ENV_TIMEZONE = 'APP_TIMEZONE';
    public const ENV_LOCALES = 'APP_LOCALES';
    // An environment variable name, not a value
    // @mago-expect lint:no-literal-password
    public const ENV_SECRET = 'APP_SECRET';
    public const ENV_IDE_PLACEHOLDER = 'DUMP_IDE_PLACEHOLDER';

    /**
     * @var array<class-string,class-string>
     */
    private const DEFAULT_IMPLEMENTATIONS = [
        // PSR-20
        ClockInterface::class => SystemClock::class,
        // PSR-3
        LoggerInterface::class => NullLogger::class,
        // Our interfaces
        DebugPageInterface::class => DebugPage::class,
        SessionProviderInterface::class => NativePhpSessionProvider::class,
        TranslatorInterface::class => Translator::class,
        InputMapperInterface::class => InputMapper::class,
        AssetsInterface::class => Assets::class,
        ResponseEmitterInterface::class => ResponseEmitter::class,
    ];

    private Paths $paths;
    private Hooks $hooks;
    private Registry $middleware;
    private bool $debug = false;
    private bool $eagerAssertions = true;
    private bool $profiling = false;
    private bool $serverTiming = false;
    private bool $manageErrorHandling = true;
    /**
     * @var list<string>
     */
    private array $locales = [];
    private TrailingSlash $trailingSlash = TrailingSlash::Preserve;
    private bool $localePrefixes = false;
    private bool $booted = false;
    private bool $booting = false;
    private bool $bootFailed = false;
    /**
     * @var list<Module>
     */
    private array $modules = [];
    private AssetSources $assetContributions;
    private ?Container $container = null;
    private ?Kernel $kernel = null;

    /**
     * It only needs the base directory that contains the conventional folders
     * (see Paths).
     *
     * Load .env.local before .env without replacing existing values, unless
     * IGNORE_DOT_ENV is enabled.
     * APP_DEBUG and APP_TIMEZONE are applied.
     */
    public function __construct(string $dir, bool $loadEnv = true)
    {
        if (!is_dir($dir)) {
            throw new InvalidArgumentException("Base directory '{$dir}' does not exist");
        }

        $this->paths = new Paths($dir);
        $this->hooks = new Hooks();
        $this->middleware = new Registry();
        $this->assetContributions = new AssetSources();

        if ($loadEnv && !Env::getBool(self::IGNORE_DOT_ENV)) {
            $local = $this->paths->base('.env.local');
            $default = $this->paths->base('.env');

            if (is_file($local)) {
                Env::load($local);
            }
            if (is_file($default)) {
                Env::load($default);
            }
        }

        if (Env::has(self::ENV_DEBUG)) {
            $this->debug = Env::getBool(self::ENV_DEBUG);
        }
        if (Env::has(self::ENV_LOCALES)) {
            $this->setLocales(Env::getList(self::ENV_LOCALES));
        }
        // Without APP_TIMEZONE Kaly leaves the global timezone alone:
        // php.ini or a date_default_timezone_set() done before boot survives.
        // An empty APP_TIMEZONE value falls back to 'UTC' via getString().
        if (Env::has(self::ENV_TIMEZONE)) {
            date_default_timezone_set(Env::getString(self::ENV_TIMEZONE, 'UTC'));
        }
    }

    public static function create(string $dir, bool $loadEnv = true): self
    {
        return new self($dir, $loadEnv);
    }

    /**
     * The recommended Kaly application profile: explicit conventions on top
     * of the neutral primitives.
     *
     * `create()` owns the true defaults (`Preserve`, no locale prefixes) and
     * canonicalizes nothing. `default()` is a preset, not those defaults: it
     * opts into the recommended topology (`Remove` with locale prefixes).
     * `APP_LOCALES` alone never decides the url topology; `default()` already
     * made that choice explicitly, `create()` leaves it to `routing()`.
     */
    public static function default(string $dir, bool $loadEnv = true): self
    {
        return (new self($dir, $loadEnv))->routing(TrailingSlash::Remove, true);
    }

    // #region Configuration

    /**
     * Force the debug mode, driven by APP_DEBUG by default
     *
     * This is the setter: read the state with isDebug(), never with debug().
     */
    public function debug(bool $debug = true): self
    {
        $this->assertNotBooted('debug mode');
        $this->debug = $debug;
        return $this;
    }

    public function isDebug(): bool
    {
        return $this->debug;
    }

    /**
     * Decide whether Kaly owns PHP's global error handling.
     *
     * By default boot() installs a process-wide error handler and adjusts
     * error_reporting/display_errors, and shutdown() restores the previous
     * values. Disable it when an external runtime or another framework
     * already owns those globals: Kaly then leaves them untouched. The
     * default is unchanged.
     */
    public function errorHandling(bool $enabled = true): self
    {
        $this->assertNotBooted('PHP error handling');
        $this->manageErrorHandling = $enabled;
        return $this;
    }

    /**
     * Control optional DI registration assertions for modules and the application.
     */
    public function eagerAssertions(bool $enabled = true): self
    {
        $this->assertNotBooted('eager assertions');
        $this->eagerAssertions = $enabled;
        return $this;
    }

    /** Enable native request-stage measurements, with optional final HTTP export. */
    public function profiling(bool $enabled = true, bool $serverTiming = false): self
    {
        $this->assertNotBooted('profiling');
        $this->profiling = $enabled;
        $this->serverTiming = $serverTiming;
        return $this;
    }

    /**
     * The locales of the application, the first one is the default. Driven by
     * APP_LOCALES (eg: `fr,en`) by default. Locales describe i18n, never a url
     * topology: url prefixes require `routing(localePrefixes: true)` together
     * with `$module->localized()`.
     *
     * A malformed or duplicate locale is a configuration error and fails here,
     * before boot, instead of producing a router and a resolver that disagree.
     *
     * @param list<string> $locales
     */
    public function locales(array $locales): self
    {
        $this->assertNotBooted('locales');
        $this->setLocales($locales);
        return $this;
    }

    /**
     * The url canonicalization: trailing-slash policy and locale-prefix strategy.
     *
     * `APP_LOCALES` describes the i18n languages, never a url topology. Prefixes
     * are opt-in: `localePrefixes: true` activates the localized-module strategy,
     * `false` leaves every segment to routes, mounts and claims. The recommended
     * profile is `App::default()` (`Remove` with prefixes); to keep legacy urls,
     * use `routing(TrailingSlash::Add, true)` explicitly.
     */
    public function routing(TrailingSlash $trailingSlash = TrailingSlash::Preserve, bool $localePrefixes = false): self
    {
        $this->assertNotBooted('routing');
        $this->trailingSlash = $trailingSlash;
        $this->localePrefixes = $localePrefixes;
        return $this;
    }

    /**
     * Contribute a browser-ready asset directory under a new namespace.
     *
     * Contributions are merged into the conventional registry at boot, after
     * `assets/` and the module `assets/` directories. Adding the same
     * normalized directory again is idempotent; a namespace already registered
     * for another directory fails instead of replacing it. A custom
     * `AssetSources` container definition remains a full replacement and
     * cannot be combined with this additive API.
     */
    public function addAssetSource(string $namespace, string $dir): self
    {
        $this->assertNotBooted('asset sources');
        $this->assetContributions = $this->assetContributions->with($namespace, $dir);
        return $this;
    }

    /**
     * @return list<string>
     */
    public function getLocales(): array
    {
        return $this->locales;
    }

    /**
     * Adapt the complete composition once every module contributed and the
     * framework defaults are registered: this is the last explicit pass
     * before the container snapshots them. Anything declared here composes
     * with the modules and the framework defaults.
     *
     * instance(), factory(), bind() and alias() declare something new;
     * rebind() intentionally replaces something that exists.
     *
     * @param Closure(Definitions): void $configure
     */
    public function configure(Closure $configure): self
    {
        $this->assertNotBooted('container');
        $this->hooks->configure[] = $configure;
        return $this;
    }

    /**
     * @param Closure(App): void $hook Runs once the app is booted
     */
    public function onBoot(Closure $hook): self
    {
        $this->assertNotBooted('boot hooks');
        $this->hooks->boot[] = $hook;
        return $this;
    }

    /**
     * Report generic errors (HTTP exceptions are expected outcomes and skipped).
     * A failing hook never prevents the error response.
     *
     * @param Closure(Throwable, HttpContext): void $hook
     */
    public function onError(Closure $hook): self
    {
        $this->hooks->error[] = $hook;
        return $this;
    }

    /**
     * Runs once the cycle is over, with the final response available as
     * `$ctx->response()`. Ideal to flush logs or metrics.
     *
     * @param Closure(HttpContext): void $hook
     */
    public function onTerminate(Closure $hook): self
    {
        $this->hooks->terminate[] = $hook;
        return $this;
    }

    /**
     * The middleware configuration, mutable until boot completes:
     *
     * ```php
     * $app->middleware()
     *     ->incoming(TrustedProxy::class)
     *     ->routed(AuthMiddleware::class, priority: 100)
     *     ->outgoing(SecurityHeaders::class, always: true);
     * ```
     */
    public function middleware(): Registry
    {
        return $this->middleware;
    }

    // #endregion

    // #region Lifecycle

    /**
     * Load the modules, build the container and the request kernel.
     * Called automatically by handle() and run().
     *
     * Boot is one-shot: a failure is terminal. A boot runs user code
     * (`config.php`, `configure()`, `onBoot()`) with side effects an
     * autoloader registration or an external call cannot roll back, so the
     * instance never pretends a failed boot is retryable. Create a new App.
     */
    public function boot(): self
    {
        if ($this->booted) {
            throw new LogicException('App is already booted');
        }
        if ($this->booting) {
            throw new LogicException('App is already booting');
        }
        if ($this->bootFailed) {
            throw new LogicException('App boot previously failed; create a new App instance');
        }

        $this->booting = true;

        try {
            if ($this->manageErrorHandling) {
                ErrorHandler::configureDefaults($this->debug);
            }

            if ($this->debug) {
                $this->paths->ensureAll();
            }

            $this->container = new Container($this->buildDefinitions());
            $this->kernel = new Kernel(
                $this->createRequestHandler(),
                $this->container->get(ExceptionHandlerInterface::class),
                $this->container->get(StreamFactoryInterface::class),
                $this->hooks,
                new OutgoingRunner($this->container, $this->middleware, $this->hooks->error(...)),
                $this->container->get(SessionProviderInterface::class),
                $this->container->get(CookiePolicy::class),
                profiling: $this->profiling,
                serverTiming: $this->serverTiming,
                clock: $this->container->get(ClockInterface::class),
            );

            $this->hooks->boot($this);
            $this->middleware->lock();

            // Available only once everything above succeeded
            $this->booted = true;
        } catch (Throwable $ex) {
            // Drop the half-built state and mark the instance unusable
            $this->container = null;
            $this->kernel = null;
            $this->modules = [];
            $this->bootFailed = true;
            throw $ex;
        } finally {
            $this->booting = false;
        }

        return $this;
    }

    public function isBooted(): bool
    {
        return $this->booted;
    }

    /**
     * Handle a request and return its response. Boots the app if needed.
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if (!$this->booted) {
            $this->boot();
        }

        return $this->kernel()->handle($request);
    }

    /**
     * The SAPI entry point: build the request from the globals (unless one is
     * given), handle it and emit the response. A failure during boot still
     * produces a proper 500.
     */
    public function run(?ServerRequestInterface $request = null): void
    {
        try {
            if (!$this->booted) {
                $this->boot();
            }
            $response = $this->handle($request ?? $this->requestFromGlobals());
        } catch (Throwable $ex) {
            if ($this->container !== null && $ex instanceof \Kaly\Http\Exception\HttpExceptionInterface) {
                $response = $this->container->get(ExceptionHandlerInterface::class)->toResponse($ex, $request);
                $this->container->get(ResponseEmitterInterface::class)->emit($response);
                return;
            }
            ErrorHandler::setServerErrorCode(500);
            echo ErrorHandler::generateError($ex);
            return;
        }

        $this->container()->get(ResponseEmitterInterface::class)->emit($response);
    }

    /**
     * Restore the PHP error-handling globals owned by boot().
     *
     * Useful in tests and long-lived worker runtimes that boot several
     * applications in one process; a PHP request that is ending needs no
     * explicit shutdown.
     */
    public function shutdown(): void
    {
        if ($this->manageErrorHandling) {
            ErrorHandler::restoreDefaults();
        }
    }

    // #endregion

    // #region Services

    public function paths(): Paths
    {
        return $this->paths;
    }

    /**
     * @internal Loaded modules are framework state, not application configuration
     *
     * @return list<Module>
     */
    public function modules(): array
    {
        $this->assertBooted();
        return $this->modules;
    }

    /**
     * Explicit escape hatch for tests and integration: reach into the
     * container directly instead of growing App shortcuts per service.
     */
    public function container(): Container
    {
        $this->assertBooted();
        assert($this->container !== null);
        return $this->container;
    }

    /**
     * @internal The kernel is the fixed request cycle, not an extension point.
     * Tests and integration may inspect it; applications use handle()/run().
     */
    public function kernel(): Kernel
    {
        $this->assertBooted();
        assert($this->kernel !== null);
        return $this->kernel;
    }

    // #endregion

    // #region Internals

    /**
     * @return array{name?:string,autoload?:array{psr-4?:array<string,string|list<string>>}}
     */
    private function composerInfo(): array
    {
        $filename = $this->paths->base('composer.json');
        if (!is_file($filename)) {
            return [];
        }
        // composer.json is decoded as a plain array; callers read well-formed entries only
        /** @var array{name?:string,autoload?:array{psr-4?:array<string,string|list<string>>}} $data */
        $data = Json::decodeMap(Fs::getFile($filename));
        return $data;
    }

    /**
     * Normalize and validate the effective locale configuration. Two spellings
     * of the same locale (`fr_BE`, `fr-BE`) are a duplicate, never silently
     * deduplicated: the first locale is the default, so the order matters.
     *
     * @param list<string> $locales
     */
    private function setLocales(array $locales): void
    {
        $normalized = array_values(array_map(Locale::normalize(...), $locales));
        $seen = [];
        foreach ($normalized as $locale) {
            if (!Locale::isValid($locale)) {
                throw new InvalidArgumentException("Invalid locale '{$locale}' in APP_LOCALES or App::locales()");
            }
            if (isset($seen[$locale])) {
                throw new InvalidArgumentException("Duplicate locale '{$locale}' in APP_LOCALES or App::locales()");
            }
            $seen[$locale] = true;
        }
        $this->locales = $normalized;
    }

    /**
     * The application `assets/` directory under `app`, every module directory,
     * then the explicit package contributions. `app` always exists
     * conceptually, even when the directory is missing: sources are only read
     * by the publisher and the dev server, never by url().
     */
    private function buildAssetSources(): AssetSources
    {
        $sources = new AssetSources(['app' => $this->paths->assets()]);
        foreach ($this->modules as $module) {
            if ($module->hasAssets()) {
                $sources = $sources->with($module->id(), $module->assetsDir());
            }
        }
        foreach ($this->assetContributions->all() as $namespace => $dir) {
            // PHP casts numeric-string array keys to integers
            $sources = $sources->with((string) $namespace, $dir);
        }
        return $sources;
    }

    /**
     * A custom AssetSources binding stays supported alone, but combining it
     * with the additive API would silently discard one side of the
     * configuration.
     */
    private function assertUnambiguousAssetSources(Definitions $definitions, ?AssetSources $defaultAssetSources): void
    {
        if ($this->assetContributions->all() === []) {
            return;
        }
        if ($defaultAssetSources === null || $definitions->definitionFor(AssetSources::class) !== $defaultAssetSources) {
            throw new Ex('App::addAssetSource cannot be combined with a custom AssetSources definition');
        }
    }

    /**
     * Modules first (by priority), then the framework registrations and
     * defaults, then the configure hooks as the last explicit pass. The
     * zero-configuration renderer fills any remaining renderer gap after
     * those explicit choices. The container snapshots the result when it is
     * created.
     */
    private function buildDefinitions(): Definitions
    {
        $definitions = $this->loadModules();

        // Whatever the app (modules, configure hooks) bound explicitly wins over
        // the framework defaults below. Capture this before they are applied:
        // an explicit PSR-3 logger also receives the Kaly diagnostics.
        $explicitLogger = $definitions->has(LoggerInterface::class);

        // Register the application itself
        $definitions->instance(self::class, $this);

        // Infrastructure services (repositories reading resources/ or data/, ...) take
        // the Paths object by constructor instead of a hand-built file path.
        if (!$definitions->has(Paths::class)) {
            $definitions->instance(Paths::class, $this->paths);
        }

        // Modules can register middlewares through the container
        $definitions->instance(Registry::class, $this->middleware);

        // PSR-17 factories of the installed PSR-7 implementation
        foreach (Psr17Discovery::find() as $interface => $class) {
            if (!$definitions->has($interface)) {
                $definitions->bind($interface, $class);
            }
        }

        // Our default implementations if none are provided
        foreach (self::DEFAULT_IMPLEMENTATIONS as $interface => $className) {
            if (!$definitions->has($interface)) {
                $definitions->bind($interface, $className);
            }
        }

        $definitions->defaults(Translator::class, defaultLocale: $this->locales[0] ?? 'en');

        // A timezone is configuration, not an autowired DateTimeZone service.
        $definitions->defaults(SystemClock::class, timezone: null);

        // The root secret is read when first resolved, so an application
        // without signatures needs no APP_SECRET. Never generated silently.
        if (!$definitions->has(Secret::class)) {
            $definitions->factory(Secret::class, static function (): Secret {
                $encoded = Env::getString(self::ENV_SECRET);
                if ($encoded === '') {
                    throw new Ex(self::ENV_SECRET . ' is not configured');
                }
                try {
                    return Secret::fromBase64Url($encoded);
                } catch (InvalidArgumentException $e) {
                    throw new Ex(self::ENV_SECRET . ' is invalid: ' . $e->getMessage(), 0, $e);
                }
            });
        }

        // One CookiePolicy per App: the historical baseline unless the
        // application bound its own. Never a mutable process-global.
        if (!$definitions->has(CookiePolicy::class)) {
            $definitions->instance(CookiePolicy::class, CookiePolicy::baseline());
        }

        // The default exception handler explains failures in debug mode only
        $definitions->defaults(ExceptionHandler::class, debug: $this->debug);

        // Localized public error bodies out of the box: the handler stays the
        // historical one, translation composes around it. Rebind the
        // interface to keep untranslated bodies.
        if (!$definitions->has(ExceptionHandlerInterface::class)) {
            $definitions->bind(ExceptionHandlerInterface::class, LocalizedExceptionHandler::class);
        }

        // The public directory is a scalar, so FileServer::class resolves out
        // of the box while the PSR factories it needs stay autowired.
        $definitions->defaults(FileServer::class, publicDir: $this->paths->public());

        // Asset sources use one immutable registry shared by url generation,
        // development serving and publishing. A custom definition is the
        // historical full-replacement escape hatch.
        $defaultAssetSources = null;
        if (!$definitions->has(AssetSources::class)) {
            $defaultAssetSources = $this->buildAssetSources();
            $definitions->instance(AssetSources::class, $defaultAssetSources);
        }

        // Assets resolves out of the box: dev mode follows debug (dev urls
        // on /_assets), the production version falls back to
        // APP_ASSETS_VERSION then public/assets/.version, lazily.
        $definitions->defaults(Assets::class, publicDir: $this->paths->public(), dev: $this->debug);
        $definitions->defaults(AssetPublisher::class, publicDir: $this->paths->public());

        // A debug logger (null logger if debug is disabled) if none is provided.
        // When the application configured its own PSR-3 logger, debug
        // messages follow it instead of staying in the debug.log fallback.
        if (!$definitions->has(self::DEBUG_LOGGER)) {
            if ($explicitLogger) {
                $definitions->alias(self::DEBUG_LOGGER, LoggerInterface::class);
            } else {
                if ($this->debug) {
                    // The debug artefact belongs to the disposable runtime
                    // folder; the logs folder is created on demand so a
                    // missing folder never breaks the boot. A logger with
                    // retention is the application's own PSR-3 binding.
                    $logDir = $this->paths->logs();
                    Fs::ensureDir($logDir);
                    $definitions->factory(
                        self::DEBUG_LOGGER,
                        static fn(Container $container): FileLogger => new FileLogger(
                            Fs::join($logDir, 'debug.log'),
                            clock: $container->get(ClockInterface::class),
                        ),
                    );
                } else {
                    $definitions->bind(self::DEBUG_LOGGER, NullLogger::class);
                }
            }
        }

        // The router is made of the modules: each one resolves its own urls
        $defaultRouter = false;
        if (!$definitions->has(RouterInterface::class)) {
            $modules = $this->modules;
            $locales = $this->locales;
            $trailingSlash = $this->trailingSlash;
            $localePrefixes = $this->localePrefixes;
            $definitions->factory(
                RouterInterface::class,
                static fn(ContainerInterface $container): Router => new Router(
                    $modules,
                    $container,
                    $locales,
                    $trailingSlash,
                    $localePrefixes,
                ),
            );
            $defaultRouter = true;
        }
        if (!$definitions->has(LocaleResolver::class) && $this->locales !== []) {
            $definitions->instance(LocaleResolver::class, new LocaleResolver($this->locales[0], $this->locales));
        }

        // Last explicit pass: the application adapts the complete
        // composition. Everything above exists by now, so rebind() replaces
        // intentionally (a module service or a framework default alike),
        // while instance(), factory(), bind() and alias() declare something new.
        $this->hooks->configure($definitions);

        $this->configureDefaultDispatcherCapabilities($definitions);

        // Diagnostics reach the default router through its concrete class: the
        // same shared instance as the interface. Registered after the configure
        // hooks, and only when the id is entirely free: an application-owned
        // Router::class service, parameter or callback always wins.
        if (
            $defaultRouter
            && $definitions->has(RouterInterface::class)
            && !$definitions->has(Router::class)
            && $definitions->parametersFor(Router::class) === []
            && $definitions->callbacksFor(Router::class) === []
        ) {
            $definitions->alias(Router::class, RouterInterface::class);
        }

        // kaly-tpl is the zero-configuration renderer once installed. The
        // default comes after the explicit passes, so it only fills a gap and
        // never conflicts with a module or configure() choice.
        if (!$definitions->has(RendererInterface::class) && class_exists(ViewEngine::class) && $this->supportsKalyTplNamespaces()) {
            if (!$definitions->has(ViewEngine::class)) {
                $viewsPath = $this->defaultViewsPath();
                $debug = $this->isDebug();
                $definitions->factory(ViewEngine::class, static fn(): ViewEngine => (new ViewEngine($viewsPath))->debug($debug));
            }
            $definitions->factory(
                RendererInterface::class,
                static fn(Container $container): KalyTplRenderer => new KalyTplRenderer($container->get(ViewEngine::class)),
            );
        }

        $this->assertUnambiguousAssetSources($definitions, $defaultAssetSources);

        if ($definitions->has(ErrorViewInterface::class) && !$definitions->has(ErrorPageInterface::class)) {
            $definitions->bind(ErrorPageInterface::class, ViewErrorPage::class);
        }

        return $definitions;
    }

    /**
     * The dispatcher is needed by every request, but its conditional
     * capabilities are not. These defaults are evaluated while the container
     * autowires the dispatcher, so ordinary constructor parameter overrides,
     * callbacks and a custom Injector keep their documented meaning. The
     * closures they produce are an immutable composition plan, not cached
     * request state: the services they return remain container-owned once they
     * are needed.
     */
    private function configureDefaultDispatcherCapabilities(Definitions $definitions): void
    {
        if ($definitions->has(RequestDispatcher::class)) {
            return;
        }

        $definitions->defaults(
            RequestDispatcher::class,
            viewResponderFactory: static fn(Container $container): Closure => static fn(): ViewResponder => $container->get(
                ViewResponder::class,
            ),
            inputMapperFactory: static fn(Container $container): Closure => static function () use ($container): ?InputMapperInterface {
                if (!$container->has(InputMapperInterface::class)) {
                    return null;
                }
                return $container->get(InputMapperInterface::class);
            },
        );
    }

    /**
     * kaly-tpl template namespaces are ASCII. A module id outside that alphabet
     * cannot be registered at all: keep the historical no-renderer behavior
     * instead of letting the optional default make the whole application fail
     * to boot.
     */
    private function supportsKalyTplNamespaces(): bool
    {
        foreach ($this->modules as $module) {
            if ($module->hasTemplates() && !preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*$/', $module->id())) {
                return false;
            }
        }

        return true;
    }

    /**
     * Unnamespaced templates of the zero-configuration renderer resolve first
     * against the module of the route. Their engine root is the templates
     * folder of the module mounted on '/', so a single-module application can
     * compose layouts and partials without repeating that path; otherwise the
     * existing application base is only a neutral fallback root.
     */
    private function defaultViewsPath(): string
    {
        foreach ($this->modules as $module) {
            if ($module->hasTemplates() && in_array('/', $module->getMount(), true)) {
                return $module->templatesDir();
            }
        }

        return $this->paths->base();
    }

    /**
     * Load all modules of the modules folder
     */
    private function loadModules(): Definitions
    {
        $psr4 = $this->composerInfo()['autoload']['psr-4'] ?? [];
        $psr4Paths = [];
        foreach ($psr4 as $paths) {
            foreach ((array) $paths as $path) {
                $psr4Paths[Fs::dir($path)] = true;
            }
        }

        $modules = [];
        $order = 0;
        foreach (Module::findModulesInDir($this->paths->modules()) as $file) {
            $module = Module::fromConfig($file, $this->paths, eagerAssertions: $this->eagerAssertions);

            // If not configured in composer, autoload files in module
            $srcDir = $module->srcDir();
            $relativeDir = Fs::dir(Fs::relativePath($this->paths->base(), $srcDir));
            if (!isset($psr4Paths[$relativeDir]) && is_dir($srcDir)) {
                $module->autoloadFiles();
            }

            $module->loadConfig();

            // Without an explicit priority, the sorted discovery order
            // (100, 200...) keeps the configuration deterministic
            $order += 100;
            if ($module->getPriority() === null) {
                $module->priority($order);
            }

            $modules[] = $module;
        }

        // Lower priorities are configured first, stable on discovery order
        usort($modules, static fn(Module $a, Module $b): int => $a->getPriority() <=> $b->getPriority());
        $this->modules = $modules;

        // Strict module merging is atomic in kaly-di. Complete its service,
        // parameter and callback causes with the module ownership that only
        // the application composer knows.
        $definitions = new Definitions(eagerAssertions: $this->eagerAssertions);
        $loadedModules = [];
        foreach ($modules as $module) {
            $incoming = $module->definitions();
            try {
                $definitions->merge($incoming);
            } catch (DefinitionException $e) {
                $conflicts = self::describeModuleMergeConflicts([...$loadedModules, $module], $e);
                $message = $conflicts === []
                    ? "Definitions of module '{$module->name()}' conflict with the earlier composition"
                    : 'Conflicting DI definitions in modules: ' . implode(', ', $conflicts);
                throw new Ex(
                    $message
                        . '; merge never overrides, use rebind() in whenAllLoaded() or App::configure() for an intentional replacement'
                        . "\n"
                        . $e->getMessage(),
                    previous: $e,
                );
            }
            $loadedModules[] = $module;
        }

        // Second pass to allow conditional features across modules
        foreach ($modules as $module) {
            foreach ($module->getWhenAllLoaded() as $callback) {
                $callback($definitions);
            }
        }

        // The declarative phase is over: routing and DI are built from here
        // on, so the modules become a read model.
        foreach ($modules as $module) {
            $module->freeze();
        }

        return $definitions;
    }

    /**
     * @param list<Module> $modules
     * @return list<string>
     */
    private static function describeModuleMergeConflicts(array $modules, DefinitionException $e): array
    {
        $descriptions = [];
        foreach (self::strictMergeEntries($e->getMessage()) as [$kind, $id, $key]) {
            $owners = [];
            foreach ($modules as $module) {
                if (self::moduleOwnsMergeConflict($module, $kind, $id, $key)) {
                    $owners[] = "'" . $module->name() . "'";
                }
            }
            $owners = array_values(array_unique($owners));
            if (count($owners) < 2) {
                continue;
            }

            $label = match ($kind) {
                'parameter' => $id . '::$' . $key,
                'callback' => $id . '::' . $key,
                default => $id,
            };
            $descriptions[] = "'{$label}' (modules " . implode(', ', $owners) . ')';
        }

        return $descriptions;
    }

    /**
     * Parse the stable sections of the strict kaly-di merge diagnostic. The
     * original exception stays the cause; this reading only adds ownership
     * information that Definitions cannot know.
     *
     * @return list<array{0:string,1:string,2:string|null}>
     */
    private static function strictMergeEntries(string $message): array
    {
        $entries = [];
        $section = null;
        foreach (explode("\n", $message) as $line) {
            if (in_array(
                $line,
                [
                    'Service ids already defined:',
                    'Parameters already defined:',
                    'Callbacks already defined:',
                    'Conventions already defined:',
                ],
                true,
            )) {
                $section = substr($line, 0, -1);
                continue;
            }
            if ($section === null || !str_starts_with($line, '- ')) {
                continue;
            }

            $entry = substr($line, 2);
            if ($section === 'Service ids already defined') {
                $entries[] = ['service', $entry, null];
            } elseif ($section === 'Parameters already defined') {
                $pos = strrpos($entry, '::$');
                if ($pos !== false) {
                    $entries[] = ['parameter', substr($entry, 0, $pos), substr($entry, $pos + 3)];
                }
            } elseif ($section === 'Callbacks already defined') {
                $pos = strrpos($entry, '::');
                if ($pos !== false) {
                    $entries[] = ['callback', substr($entry, 0, $pos), substr($entry, $pos + 2)];
                }
            }
        }

        return $entries;
    }

    private static function moduleOwnsMergeConflict(Module $module, string $kind, string $id, ?string $key): bool
    {
        $definitions = $module->definitions();

        return match ($kind) {
            'service' => in_array($id, $definitions->serviceIds(), true),
            'parameter' => $key !== null && array_key_exists($key, $definitions->parametersFor($id)),
            'callback' => $key !== null && array_key_exists($key, $definitions->callbacksFor($id)),
            default => false,
        };
    }

    /**
     * Build the request pipeline. The order is fixed by the framework, only
     * the content of the middleware phases is configurable:
     *
     * ```text
     * incoming -> routing -> routed -> route middlewares -> dispatcher -> (kernel) -> outgoing -> commit
     * ```
     *
     * A custom RequestHandlerInterface binding takes precedence.
     */
    private function createRequestHandler(): RequestHandlerInterface
    {
        $container = $this->container();

        if ($container->has(RequestHandlerInterface::class)) {
            return $container->get(RequestHandlerInterface::class);
        }

        // Declared route middlewares always run, right before the controller
        $dispatcher = new RouteRunner($container->get(RequestDispatcher::class), $container);

        // The route is known from here on
        $routed = new Runner($dispatcher, $container, $this->middleware, Band::Routed);

        // Fixed structural step of the framework, not a configurable middleware
        $routing = new RoutingHandler($container->get(RouterInterface::class), $container->get(LocaleResolver::class), $routed);

        return new Runner($routing, $container, $this->middleware, Band::Incoming);
    }

    private function requestFromGlobals(): ServerRequestInterface
    {
        $container = $this->container();
        if (!$container->has(ServerRequestFactoryInterface::class) && Psr17Discovery::find() === []) {
            throw new LogicException('No PSR-7 implementation found: run `composer require nyholm/psr7` (or bind the PSR-17 factories)');
        }

        return (new ServerRequestFromGlobals(
            $container->get(ServerRequestFactoryInterface::class),
            $container->get(UriFactoryInterface::class),
            $container->get(UploadedFileFactoryInterface::class),
            $container->get(StreamFactoryInterface::class),
        ))->create();
    }

    /**
     * Available once booted, or while booting: the boot itself (and an onBoot
     * hook) reads the container and the kernel before the app is declared
     * booted.
     */
    private function assertBooted(): void
    {
        if (!$this->booted && !$this->booting) {
            throw new LogicException('App must be booted first');
        }
    }

    private function assertNotBooted(string $what): void
    {
        if ($this->booted || $this->booting) {
            throw new LogicException("Cannot change the {$what} of a booted app");
        }
    }

    // #endregion
}
