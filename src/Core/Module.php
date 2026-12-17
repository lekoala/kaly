<?php

declare(strict_types=1);

namespace Kaly\Core;

use Closure;
use Error;
use InvalidArgumentException;
use Kaly\Di\Definitions;
use Kaly\Ex;
use Kaly\Router\ResolverInterface;
use Kaly\Router\RoutePath;
use Kaly\Router\Routes;
use Kaly\Router\RouteScope;
use Kaly\Router\RoutesDeclaration;
use Kaly\Util\Fs;
use Kaly\Util\Str;
use Kaly\View\RendererInterface;
use Kaly\View\TemplatePathRegistryInterface;
use LogicException;
use Throwable;

/**
 * A folder of the modules directory:
 *
 * ```text
 * modules/shop/
 *   config.php     services and inline routing (required, may be empty)
 *   routes.php     optional routing declarations loaded after config.php
 *   src/           Shop\... classes, Shop\Controller\... controllers
 *   templates/     registered as @shop in the renderer
 * ```
 *
 * A module can keep its routing next to its services in config.php:
 *
 * ```php
 * return static function (ModuleConfig $module, Definitions $di): void {
 *     $di->bind(PaymentGateway::class, StripeGateway::class);
 *
 *     $module
 *         ->mount(['fr' => 'boutique', 'en' => 'shop'])
 *         ->localized()
 *         ->routes(function (Routes $routes): void {
 *             $routes->get('/produit/{slug}', [ProductController::class, 'show'])->name('product');
 *         });
 * };
 * ```
 *
 * The module resolves every url below its entry point with its resolvers, by
 * priority: its route tables, custom resolvers, and the convention last
 * (`controller/action/params`). Every module is mounted under its
 * decamelized name (`modules/Shop` answers on `/shop/...`), except the one
 * whose namespace is the default one (`App`), which answers without prefix.
 *
 * The concrete object is the loader's mutable declaration, then the frozen
 * framework read model after freeze(). Application closures should type the
 * narrower ModuleConfig contract: it is the configuration phase, while the
 * router consumes the frozen declaration through RouteScope.
 *
 * @internal ModuleConfig is the application-facing configuration contract
 */
final class Module implements ModuleConfig, RouteScope
{
    private string $dir;
    private string $name;
    private string $namespace;
    private ?int $priority = null;
    /**
     * @var array<string,string>|null Segment by locale, '*' for every locale
     */
    private ?array $mount = null;
    private bool $localized = false;
    private bool $conventionRouting = true;
    /**
     * @var list<array{priority:int,resolver:ResolverInterface|class-string<ResolverInterface>|RoutesDeclaration}>
     */
    private array $resolvers = [];
    /**
     * @var list<array{prefix:array<string,string>,routes:RoutesDeclaration}>
     */
    private array $claims = [];
    /**
     * @var list<class-string>
     */
    private array $middlewares = [];
    private Definitions $definitions;
    /**
     * @var list<Closure(Definitions): void>
     */
    private array $whenAllLoaded = [];
    private bool $frozen = false;

    public function __construct(
        string $dir,
        private readonly ?Paths $paths = null,
        bool $eagerAssertions = true,
    ) {
        if (!is_dir($dir)) {
            throw new InvalidArgumentException("Module directory '{$dir}' does not exist");
        }
        $this->dir = Fs::dir($dir);
        $this->name = basename($this->dir);
        // Only ASCII lowercase folder names are camelized: every other spelling is already a fixed namespace
        $first = $this->name[0];
        $this->namespace = $first >= 'a' && $first <= 'z' ? Str::camelize($this->name) : $this->name;
        $this->definitions = new Definitions(eagerAssertions: $eagerAssertions);
    }

    public static function fromConfig(string $file, ?Paths $paths = null, bool $eagerAssertions = true): self
    {
        return new self(dirname($file), $paths, $eagerAssertions);
    }

    // #region Configuration, from config.php

    /**
     * Lower priorities are configured first, so a higher priority module can
     * override their services. Defaults to the discovery order (100, 200...).
     */
    public function priority(int $priority): self
    {
        $this->assertNotFrozen();
        $this->priority = $priority;
        return $this;
    }

    /**
     * The root namespace of the module classes, the camelized folder name by default
     */
    public function namespace(string $namespace): self
    {
        $this->assertNotFrozen();
        $this->namespace = trim($namespace, '\\');
        return $this;
    }

    /**
     * The url segment the module answers under, its decamelized name by
     * default. A localized module can have one segment per locale.
     *
     * Mount '/' to own the root: the module answers the urls that carry no
     * prefix (under every locale prefix when localized). A single module
     * may do so; it becomes the default module of the router.
     *
     * @param string|array<string,string> $segment 'shop', '/', or ['fr' => 'boutique', 'en' => 'shop']
     */
    public function mount(string|array $segment): self
    {
        $this->assertNotFrozen();
        $segments = is_array($segment) ? $segment : ['*' => $segment];
        $this->mount = array_map(static function (string $s): string {
            $trimmed = trim($s, '/');
            return $trimmed === '' ? '/' : $trimmed;
        }, $segments);
        return $this;
    }

    /**
     * Its urls carry the locale prefix (/fr/boutique/...). The locales are the
     * ones of the application (APP_LOCALES).
     */
    public function localized(bool $localized = true): self
    {
        $this->assertNotFrozen();
        $this->localized = $localized;
        return $this;
    }

    /**
     * Declare routes below the module entry point. Paths are relative to it:
     * in a module mounted on 'shop', '/cart' answers on /shop/cart/.
     *
     * Every call feeds the same logical table: GET and POST declared in two
     * calls share one match space, and collisions or duplicate names fail
     * together when the table compiles. Route precedence uses the priority
     * of each route, not the declaration.
     *
     * Route names are local to the module, and qualified from the outside:
     * `shop:cart` (the default module may omit its prefix). A name identifies
     * exactly one route of the module, across its table and its claims.
     *
     * @param Closure(Routes): void $routes
     */
    public function routes(Closure $routes): self
    {
        $this->assertNotFrozen();
        $this->resolvers[] = ['priority' => 0, 'resolver' => new RoutesDeclaration($routes)];
        return $this;
    }

    /**
     * Resolve urls of the module with a custom resolver, eg: pages stored in
     * a database. It runs by priority around the route table (0) and the
     * convention (1000), and returns null for urls it does not know.
     *
     * @param ResolverInterface|class-string<ResolverInterface> $resolver A class is resolved from the container
     */
    public function resolver(ResolverInterface|string $resolver, int $priority = 0): self
    {
        $this->assertNotFrozen();
        $this->resolvers[] = ['priority' => $priority, 'resolver' => $resolver];
        return $this;
    }

    /**
     * Own a path outside of the module segment, with its own route table.
     * Paths of the table are relative to the claimed prefix. Claims are
     * explicit on purpose: two claims on the same prefix, or a claim inside
     * another module segment, fail at boot.
     *
     * @param string|array<string,string> $prefix '/about', or ['fr' => '/a-propos', 'en' => '/about']
     * @param Closure(Routes): void $routes
     */
    public function claim(string|array $prefix, Closure $routes): self
    {
        $this->assertNotFrozen();
        $prefixes = is_array($prefix) ? $prefix : ['*' => $prefix];
        $this->claims[] = [
            'prefix' => array_map(RoutePath::join(...), $prefixes),
            'routes' => new RoutesDeclaration($routes),
        ];
        return $this;
    }

    /**
     * Only expose what the route tables and custom resolvers declare
     */
    public function withoutConventionRouting(): self
    {
        $this->assertNotFrozen();
        $this->conventionRouting = false;
        return $this;
    }

    /**
     * Run these middlewares around every route resolved by this module,
     * including its claims: outermost first, each middleware once.
     *
     * @param class-string ...$middlewares
     */
    public function middleware(string ...$middlewares): self
    {
        $this->assertNotFrozen();
        $this->middlewares = Routes::mergeMiddlewares(
            $this->middlewares,
            Routes::normalizeMiddlewares(array_values($middlewares), "module '{$this->name}'"),
        );
        return $this;
    }

    /**
     * Adapt to the other modules: the callback receives the merged definitions
     * of every module, once they are all loaded.
     *
     * @param Closure(Definitions): void $callback
     */
    public function whenAllLoaded(Closure $callback): self
    {
        $this->assertNotFrozen();
        $this->whenAllLoaded[] = $callback;
        return $this;
    }

    public function definitions(): Definitions
    {
        return $this->definitions;
    }

    // #endregion

    // #region Read

    public function dir(string ...$segments): string
    {
        return $this->append($this->dir, $segments);
    }

    /**
     * The application paths, available to configuration when the module is loaded by an App.
     *
     * This is configuration context, never service access: services still come
     * from the definitions or the container factories that receive them.
     */
    public function paths(): Paths
    {
        if ($this->paths === null) {
            throw new LogicException("Module '{$this->name}' is not attached to an application: paths are available when loaded by App");
        }

        return $this->paths;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function getNamespace(): string
    {
        return $this->namespace;
    }

    public function getPriority(): ?int
    {
        return $this->priority;
    }

    /**
     * The identity of the module in route names (`shop:cart`)
     */
    public function id(): string
    {
        return Str::decamelize($this->name);
    }

    /**
     * @return array<string,string> Segment by locale, '*' for every locale
     */
    public function getMount(): array
    {
        return $this->mount ?? ['*' => $this->id()];
    }

    public function isLocalized(): bool
    {
        return $this->localized;
    }

    public function hasConventionRouting(): bool
    {
        return $this->conventionRouting;
    }

    /**
     * @return list<array{priority:int,resolver:ResolverInterface|class-string<ResolverInterface>|RoutesDeclaration}>
     */
    public function resolvers(): array
    {
        return $this->resolvers;
    }

    /**
     * @return list<array{prefix:array<string,string>,routes:RoutesDeclaration}>
     */
    public function claims(): array
    {
        return $this->claims;
    }

    /**
     * @return list<class-string>
     */
    public function middlewares(): array
    {
        return $this->middlewares;
    }

    /**
     * @return list<Closure(Definitions): void>
     */
    public function getWhenAllLoaded(): array
    {
        return $this->whenAllLoaded;
    }

    public function configPath(): string
    {
        return $this->dir . '/config.php';
    }

    public function srcDir(string ...$segments): string
    {
        return $this->append(Fs::join($this->dir, 'src'), $segments);
    }

    public function templatesDir(string ...$segments): string
    {
        return $this->append(Fs::join($this->dir, 'templates'), $segments);
    }

    public function hasTemplates(): bool
    {
        return is_dir($this->templatesDir());
    }

    /**
     * Browser-ready static files of the module (`modules/Foo/assets/`).
     *
     * Kaly preserves their relative paths and contents: it serves them in
     * development and publishes them in production, but never parses,
     * compiles, bundles, minifies, rewrites, or resolves frontend
     * dependencies.
     */
    public function assetsDir(string ...$segments): string
    {
        return $this->append(Fs::join($this->dir, 'assets'), $segments);
    }

    public function hasAssets(): bool
    {
        return is_dir($this->assetsDir());
    }

    /**
     * @param array<array-key,string> $segments
     */
    private function append(string $root, array $segments): string
    {
        return $segments === [] ? $root : Fs::join($root, ...array_values($segments));
    }

    // #endregion

    /**
     * Modules need a config.php file (even if it's empty). This avoids having is_file checks in the loop
     * @return array<string>
     */
    public static function findModulesInDir(string $dir): array
    {
        // Sort results by name so that module discovery is deterministic
        // across filesystems. Priority is assigned in this order.
        $files = glob($dir . '/*/config.php');
        if (!$files) {
            $files = [];
        }
        sort($files);
        return $files;
    }

    /**
     * Autoloading should really be handled by composer but this helps
     */
    public function autoloadFiles(): void
    {
        spl_autoload_register(function (string $class): void {
            // Namespace doesn't match (could be A\Multiple\Separator\MyClass)
            $prefix = $this->namespace . '\\';
            if (!str_starts_with($class, $prefix)) {
                return;
            }

            // Look for a file in src directory
            $file = $this->srcDir() . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
        });
    }

    public function loadConfig(): void
    {
        // Set templates dir automatically for renderers that support paths
        if ($this->hasTemplates()) {
            $this->definitions->callback(RendererInterface::class, function (RendererInterface $renderer): void {
                if ($renderer instanceof TemplatePathRegistryInterface) {
                    $renderer->setPath($this->id(), $this->templatesDir());
                }
            });
        }

        $config = $this->includeFile($this->configPath());
        if ($config instanceof Closure) {
            try {
                $config($this, $this->definitions);
            } catch (Throwable $e) {
                throw new Ex("Module '{$this->name}' config.php failed: {$e->getMessage()}", 0, $e);
            }
        } elseif ($config !== null) {
            throw new Ex("Module '{$this->name}' config.php must return a function (ModuleConfig \$module, Definitions \$di): void");
        }

        $routesPath = $this->dir . '/routes.php';
        if (is_file($routesPath)) {
            $this->loadRoutes($routesPath);
        }
    }

    private function loadRoutes(string $path): void
    {
        try {
            $routes = $this->includeFile($path);
            if (!$routes instanceof Closure) {
                throw new Ex('routes.php must return a function (ModuleConfig $module): void');
            }

            $routes($this);
        } catch (Throwable $e) {
            throw new Ex("Module '{$this->name}' routes.php failed: {$e->getMessage()}", 0, $e);
        }
    }

    /**
     * Freeze the declaration: from here on the module is a read model for
     * routing and DI. Called by App once every module contributed, after the
     * whenAllLoaded second pass. Like App::assertNotBooted().
     */
    public function freeze(): void
    {
        $this->frozen = true;
    }

    public function isFrozen(): bool
    {
        return $this->frozen;
    }

    private function assertNotFrozen(): void
    {
        if ($this->frozen) {
            throw new LogicException("Module '{$this->name}' is frozen and can no longer be modified");
        }
    }

    /**
     * Include a module file in an empty scope: no local variable and no $this
     * leak into it. A file that returns nothing gives null.
     */
    private function includeFile(string $file): mixed
    {
        $includer = static fn(string $file): mixed => require $file;
        try {
            $result = $includer($file);
        } catch (Error $e) {
            if ($file === $this->configPath() && str_contains($e->getMessage(), '$this')) {
                throw new Ex(
                    "Module '{$this->name}' "
                    . basename($file)
                    . ' uses $this: return a function (ModuleConfig $module, Definitions $di): void instead',
                    0,
                    $e,
                );
            }
            throw $e;
        }
        return $result === 1 ? null : $result;
    }
}
