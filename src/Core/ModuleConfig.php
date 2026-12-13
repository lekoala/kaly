<?php

declare(strict_types=1);

namespace Kaly\Core;

use Closure;
use Kaly\Di\Definitions;
use Kaly\Router\ResolverInterface;
use Kaly\Router\Routes;

/**
 * The application-facing configuration surface of a module.
 *
 * A module declaration has two phases. While `config.php` and `routes.php`
 * load, the application uses this small DSL to contribute services, routing
 * and middleware. Once every module has contributed, the framework freezes
 * the declaration and reads it as a routing model; mutation methods are no
 * longer valid application operations.
 */
interface ModuleConfig
{
    /**
     * Lower priorities are configured first, so a higher priority module can
     * override their services. Defaults to the discovery order (100, 200...).
     */
    public function priority(int $priority): self;

    /**
     * The root namespace of the module classes, the camelized folder name by default.
     */
    public function namespace(string $namespace): self;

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
    public function mount(string|array $segment): self;

    /**
     * Its urls carry the locale prefix (/fr/boutique/...). The locales are the
     * ones of the application (APP_LOCALES).
     */
    public function localized(bool $localized = true): self;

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
    public function routes(Closure $routes): self;

    /**
     * Resolve urls of the module with a custom resolver, eg: pages stored in
     * a database. It runs by priority around the route table (0) and the
     * convention (1000), and returns null for urls it does not know.
     *
     * @param ResolverInterface|class-string<ResolverInterface> $resolver A class is resolved from the container
     */
    public function resolver(ResolverInterface|string $resolver, int $priority = 0): self;

    /**
     * Own a path outside of the module segment, with its own route table.
     * Paths of the table are relative to the claimed prefix. Claims are
     * explicit on purpose: two claims on the same prefix, or a claim inside
     * another module segment, fail at boot.
     *
     * @param string|array<string,string> $prefix '/about', or ['fr' => '/a-propos', 'en' => '/about']
     * @param Closure(Routes): void $routes
     */
    public function claim(string|array $prefix, Closure $routes): self;

    /**
     * Only expose what the route tables and custom resolvers declare.
     */
    public function withoutConventionRouting(): self;

    /**
     * Run these middlewares around every route resolved by this module,
     * including its claims: outermost first, each middleware once.
     *
     * @param class-string ...$middlewares
     */
    public function middleware(string ...$middlewares): self;

    /**
     * Adapt to the other modules: the callback receives the merged definitions
     * of every module, once they are all loaded.
     *
     * @param Closure(Definitions): void $callback
     */
    public function whenAllLoaded(Closure $callback): self;

    /**
     * The application paths, available to configuration when the module is loaded by an App.
     *
     * This is configuration context, never service access: services still come
     * from the definitions or the container factories that receive them.
     */
    public function paths(): Paths;
}
