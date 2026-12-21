<?php

declare(strict_types=1);

namespace Kaly\Router;

use Kaly\Ex;
use Kaly\Http\Exception\RedirectException;
use Kaly\Util\Str;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Hierarchical router: every url belongs to exactly one module, which
 * resolves it alone.
 *
 * ```text
 * /fr/boutique/panier/ajouter/42
 *  │    │         └── resolved by the Shop module resolvers, by priority
 *  │    └── entry point: claim (longest prefix) > mount > default module
 *  └── locale, when the application declares locales
 * ```
 *
 * Nothing is global: a module never sees the urls of another one, and
 * resolving a request costs a lookup plus the resolvers of a single module,
 * whatever the size of the application. Everything a module answers is
 * declared in its config.php.
 *
 * The router is a shared service built at boot: route tables are compiled on
 * their first use and kept in memory, the per-request state lives in locals.
 *
 * @phpstan-type DescribedRoute array{path:string,locale:?string,methods:list<string>,name:?string,controller:class-string,action:string,priority:int,middlewares:list<class-string>}
 * @phpstan-type DescribedTableResolver array{type:'table',class:string,routes:list<DescribedRoute>}
 * @phpstan-type DescribedPassiveResolver array{type:'convention'|'custom',class:string}
 * @phpstan-type DescribedResolver DescribedTableResolver|DescribedPassiveResolver
 * @phpstan-type DescribedModule array{namespace:string,mount:array<string,string>,localized:bool,middlewares:list<class-string>,resolvers:list<DescribedResolver>}
 * @phpstan-type DescribedClaim array{module:string,prefix:string,locale:?string,routes:list<DescribedRoute>}
 * @phpstan-type RouterDescriptionData array{defaultModule:?string,locales:list<string>,localePrefixes:bool,trailingSlash:string,modules:array<string,DescribedModule>,claims:list<DescribedClaim>}
 */
final class Router implements RouterInterface
{
    /**
     * @var array<string,RouteScope> By module id
     */
    private array $modules = [];

    /**
     * @var array<string,string> Module namespace => module id
     */
    private array $namespaces = [];

    /**
     * @var array<string,list<ResolverInterface|class-string<ResolverInterface>>> By module id, in priority order
     */
    private array $resolvers = [];

    /**
     * @var array<string,TableResolver> The route table of each module entry point, by module id
     */
    private array $tables = [];

    /**
     * Actions owned by explicit routing, by module id: once a controller
     * action appears in a route table, the convention neither resolves nor
     * generates a url for it. Custom resolvers claim nothing automatically.
     *
     * @var array<string,array<string,true>> By module id, `Controller::action` => true
     */
    private array $ownedActions = [];

    /**
     * @var array<string,array<string,string>> Locale ('*' for any) => segment => module id
     */
    public private(set) array $mounts = [];

    /**
     * @var list<array{id:string,locale:?string,segments:list<string>,table:TableResolver}> Longest first
     */
    private array $claims = [];

    /**
     * The module that answers urls carrying no prefix, if the application
     * declares one (the module mounted on '/').
     */
    public private(set) ?string $defaultModule = null;

    /**
     * @var list<string>
     */
    public readonly array $locales;

    private ConventionResolver $convention;

    /**
     * @internal Built by App from frozen module declarations; applications consume RouterInterface
     *
     * @param list<RouteScope> $modules
     * @param list<string> $locales The application locales, the first one is the default. Locales alone never activate url prefixes: see $localePrefixes
     * @param bool $localePrefixes Whether modules declaring localized() carry the locale prefix in their urls
     */
    public function __construct(
        array $modules,
        private ?ContainerInterface $container = null,
        array $locales = [],
        private TrailingSlash $trailingSlash = TrailingSlash::Preserve,
        private bool $localePrefixes = false,
    ) {
        $this->locales = array_values(array_map(strtolower(...), $locales));
        $this->convention = new ConventionResolver($trailingSlash);

        foreach ($modules as $module) {
            $this->register($module);
        }
        foreach ($modules as $module) {
            $this->registerClaims($module);
        }
        usort($this->claims, static fn(array $a, array $b): int => count($b['segments']) <=> count($a['segments']));
    }

    // #region Matching

    public function match(ServerRequestInterface $request): Route
    {
        RedirectUris::ensureTrailingSlash($request, $this->trailingSlash);

        $path = $request->getUri()->getPath();
        $all = RoutePath::segments($path);

        [$locale, $segments] = $this->stripLocale($request, $all);
        $effective = $locale ?? $this->locales[0] ?? null;

        [$id, $entry, $remaining, $table] = $this->entry($request, $segments, $effective);
        $module = $this->modules[$id];
        $this->enforceLocale($request, $module, $locale, $all);

        $prefix = ($locale !== null ? '/' . $locale : '') . $entry;
        $routeRequest = new RouteRequest(
            $request,
            $remaining,
            $prefix,
            $module->getNamespace(),
            $effective,
            localeExplicit: $locale !== null,
            moduleId: $id,
        );

        // The route comes back final: module and locale already inside,
        // the name already qualified by the table that matched.
        return $this->resolveIn($id, $table !== null ? [$table] : $this->resolvers[$id], $routeRequest);
    }

    /**
     * Consume a leading locale segment, if any
     *
     * @param list<string> $segments
     * @return array{0:?string,1:list<string>}
     */
    private function stripLocale(ServerRequestInterface $request, array $segments): array
    {
        if (
            !$this->localePrefixes
            || $this->locales === []
            || !isset($segments[0])
            || !in_array(strtolower($segments[0]), $this->locales, true)
        ) {
            return [null, $segments];
        }
        $given = (string) array_shift($segments);
        $locale = strtolower($given);
        // The default locale alone is the home page
        if ($segments === [] && $locale === $this->locales[0]) {
            throw $this->redirect($request, $given, '');
        }
        // A single canonical spelling: the locale prefix is lowercase
        if ($given !== $locale) {
            throw $this->redirect($request, $given, $locale);
        }
        return [$locale, $segments];
    }

    /**
     * One canonical url: the locale prefix is there if and only if the module
     * is localized
     *
     * @param list<string> $all Every segment of the path
     */
    private function enforceLocale(ServerRequestInterface $request, RouteScope $module, ?string $locale, array $all): void
    {
        if (!$this->localePrefixes) {
            return;
        }
        $localized = $module->isLocalized() && $this->locales !== [];
        if ($locale !== null && !$localized) {
            throw $this->redirect($request, $all[0], '');
        }
        if ($locale === null && $localized && $all !== []) {
            $uri = $request->getUri();
            throw new RedirectException(RedirectUris::toPath(
                $request,
                '/' . $this->locales[0] . '/' . ltrim($uri->getPath(), '/'),
                $this->trailingSlash,
            ));
        }
    }

    /**
     * Run the resolvers of one module in order: the first route wins, and a
     * 405 is authoritative — a path a resolver knows for other methods only
     * never falls through to the resolvers that follow.
     *
     * @param list<ResolverInterface|class-string<ResolverInterface>> $resolvers
     */
    private function resolveIn(string $id, array $resolvers, RouteRequest $request): Route
    {
        $reasons = [];
        foreach ($resolvers as $resolver) {
            if (is_string($resolver)) {
                $resolver = $this->resolveService($resolver);
            }
            $candidate = $request;
            if ($resolver instanceof ConventionResolver) {
                // The convention ignores owned actions without reinterpreting
                // them. Tables stay uncompiled until the convention actually
                // runs: a custom resolver answering first costs nothing.
                $candidate = $request->withOwnedActions($this->ownedActions($id));
            }
            try {
                $route = $resolver->resolve($candidate);
            } catch (RouteNotFoundException $miss) {
                // "Not mine, and here is why": the next resolver gets its chance
                $reasons[] = $resolver::class . ': ' . $miss->getMessage();
                continue;
            }
            if ($route !== null) {
                $scopeMiddlewares = $this->modules[$id]->middlewares();
                if ($scopeMiddlewares !== []) {
                    return $route->withMiddlewares(Routes::mergeMiddlewares($scopeMiddlewares, $route->middlewares));
                }

                return $route;
            }
        }

        $why = $reasons === [] ? 'no resolver knows it' : implode('; ', $reasons);
        throw new RouteNotFoundException("Route '{$request->request->getUri()->getPath()}' not found in module '{$id}': {$why}");
    }

    /**
     * Find the entry point of a path: a claim (longest prefix first), a
     * mounted segment, or the default module.
     *
     * @param list<string> $segments
     * @return array{0:string,1:string,2:list<string>,3:?TableResolver} Module id, consumed entry, remaining segments, claim table
     */
    private function entry(ServerRequestInterface $request, array $segments, ?string $locale): array
    {
        foreach ($this->claims as $claim) {
            if ($claim['locale'] !== null && $claim['locale'] !== $locale) {
                continue;
            }
            $size = count($claim['segments']);
            if (array_slice($segments, 0, $size) === $claim['segments']) {
                return [$claim['id'], '/' . implode('/', $claim['segments']), array_slice($segments, $size), $claim['table']];
            }
        }

        $first = $segments[0] ?? null;
        if ($first !== null) {
            $canonical = Str::decamelize($first);
            $id = $this->mounts[$locale ?? '*'][$canonical] ?? $this->mounts['*'][$canonical] ?? null;
            if ($id !== null) {
                // A single canonical url: /Shop/ or /SHOP/ redirect to /shop/
                if ($first !== $canonical) {
                    throw $this->redirect($request, $first, $canonical);
                }
                return [$id, '/' . $canonical, array_slice($segments, 1), null];
            }
        }

        if ($this->defaultModule === null) {
            $known = [];
            foreach ($this->modules as $id => $module) {
                foreach ($module->getMount() as $locale => $segment) {
                    $where = $segment === '/' ? '/' : "/{$segment}/";
                    $known[] = $locale === '*' ? "'{$id}' on {$where}" : "'{$id}' on /{$locale}{$where}";
                }
            }
            $hint = $known === [] ? 'no module is registered' : 'known modules: ' . implode(', ', $known);
            throw new RouteNotFoundException(
                "Route '{$request->getUri()->getPath()}' not found: no module owns the root (mount('/') in a config.php); {$hint}",
            );
        }
        return [$this->defaultModule, '', $segments, null];
    }

    // #endregion

    // #region Generation

    public function url(string $name, array $params = [], ?string $locale = null): string
    {
        [$id, $local] = $this->splitName($name);
        $locale = $this->localeFor($locale);

        // A name identifies exactly one route of the module: its table or one
        // of its claims. Duplicates within the table already failed at compile
        // time; a name shared with a claim fails here instead of silently
        // returning the first match.
        $candidates = [];
        if (isset($this->tables[$id])) {
            $table = $this->tables[$id];
            $definition = $table->collection()->byName($local);
            if ($definition !== null) {
                $candidates[] = [$table, $definition, null];
            }
        }
        foreach ($this->claims as $claim) {
            if ($claim['id'] !== $id || $claim['locale'] !== null && $claim['locale'] !== $locale) {
                continue;
            }
            $definition = $claim['table']->collection()->byName($local);
            if ($definition !== null) {
                $candidates[] = [$claim['table'], $definition, $claim];
            }
        }

        if (count($candidates) > 1) {
            $where = array_map(
                static fn(array $candidate): string => $candidate[1]->controller . '::' . $candidate[1]->action,
                $candidates,
            );
            throw new RouteGenerationException(
                "Duplicate route name '{$name}' (" . implode(' and ', $where) . '): a name must identify exactly one route of the module',
            );
        }
        if ($candidates === []) {
            throw new RouteGenerationException("Unknown route '{$name}'");
        }
        [$table, $definition, $claim] = $candidates[0];
        $path = $table->path($definition, $params, $locale);
        if ($claim === null) {
            return $this->build($id, $this->mountFor($id, $locale) . $path, $params, $locale);
        }
        return $this->build($id, '/' . implode('/', $claim['segments']) . $path, $params, $locale);
    }

    public function urlFor(string|array $handler, array $params = [], ?string $locale = null): string
    {
        [$controller, $action] = Routes::normalizeHandler($handler);
        $namespace = (string) Route::moduleOf($controller);
        $id = $this->namespaces[$namespace] ?? null;
        if ($id === null) {
            throw new RouteGenerationException("No module is registered for '{$controller}'");
        }
        if (!$this->modules[$id]->hasConventionRouting()) {
            throw new RouteGenerationException(
                "Module '{$id}' has no conventional urls (withoutConventionRouting()): generate '{$controller}::{$action}' by its route name",
            );
        }
        if (isset($this->ownedActions($id)[RouteCollection::canonicalTarget($controller, $action)])) {
            // Explicit routing owns the action: urlFor() takes action
            // arguments while url() takes route placeholders, so Kaly never
            // guesses which explicit route was meant
            $names = $this->namedRoutesFor($id, $controller, $action);
            if (count($names) === 1) {
                throw new RouteGenerationException(
                    "'{$controller}::{$action}' is explicitly routed and has no conventional url: use route '{$names[0]}'",
                );
            }
            if ($names !== []) {
                throw new RouteGenerationException(
                    "'{$controller}::{$action}' is explicitly routed by multiple routes; generate one by name",
                );
            }
            throw new RouteGenerationException(
                "'{$controller}::{$action}' is explicitly routed and has no conventional url: generate it by its route name",
            );
        }
        $locale = $this->localeFor($locale);
        $path = $this->convention->path($controller, $action, array_values($params));

        return $this->build($id, $this->mountFor($id, $locale) . $path, [], $locale);
    }

    /**
     * @return array{0:string,1:string}
     */
    private function splitName(string $name): array
    {
        if (str_contains($name, ':')) {
            [$id, $local] = explode(':', $name, 2);
        } else {
            $id = $this->defaultModule ?? throw new RouteGenerationException("Route name '{$name}' must be qualified: 'module:name'");
            $local = $name;
        }
        if (!isset($this->modules[$id])) {
            throw new RouteGenerationException("Unknown module '{$id}' in route name '{$name}'");
        }
        return [$id, $local];
    }

    private function localeFor(?string $locale): ?string
    {
        if ($locale === null) {
            return $this->locales[0] ?? null;
        }
        $locale = strtolower($locale);
        if ($this->locales !== [] && !in_array($locale, $this->locales, true)) {
            throw new RouteGenerationException("Invalid locale '{$locale}'");
        }
        return $locale;
    }

    private function mountFor(string $id, ?string $locale): string
    {
        if ($id === $this->defaultModule) {
            return '';
        }
        $mount = $this->modules[$id]->getMount();
        if ($locale !== null && !isset($mount[$locale]) && !isset($mount['*'])) {
            throw new RouteGenerationException(
                "Module '{$id}' has no mount for locale '{$locale}': generating it would produce an url no route matches",
            );
        }
        return '/' . ($mount[$locale ?? '*'] ?? $mount['*'] ?? (string) reset($mount));
    }

    /**
     * @param array<string,mixed> $query
     */
    private function build(string $id, string $path, array $query, ?string $locale): string
    {
        if ($locale !== null && $this->localePrefixes && $this->modules[$id]->isLocalized() && $this->locales !== []) {
            // The home of the default locale has no prefix, whether it is
            // declared as '' (convention, claim) or '/' (explicit route)
            $isHome = ($path === '' || $path === '/') && $locale === $this->locales[0];
            $path = $isHome ? '' : '/' . $locale . $path;
        }
        $url = $path === '' ? '/' : $path;
        $url = match ($this->trailingSlash) {
            TrailingSlash::Add => RoutePath::withTrailingSlash($url),
            TrailingSlash::Remove => RoutePath::withoutTrailingSlash($url),
            TrailingSlash::Preserve => $url,
        };
        if (($queryString = http_build_query($query)) !== '') {
            $url .= '?' . $queryString;
        }
        return $url;
    }

    // #endregion

    // #region Introspection

    /**
     * A serializable snapshot of the routing declaration, in effective
     * resolution order.
     *
     * Paths stay local to their module entry point or claim: mounts, locales
     * and claims are represented separately, so inspection never reimplements
     * url generation. Custom resolvers are reported by class without being
     * resolved from the container or executed. Describing table resolvers
     * compiles their tables through the same lazy compilation path as matching
     * and generation; no controller is instantiated.
     *
     * The result contains only scalars and arrays and can be encoded as JSON.
     *
     * @return RouterDescriptionData
     */
    public function describe(): array
    {
        return RouterInspector::describe(
            $this->modules,
            $this->resolvers,
            $this->claims,
            $this->defaultModule,
            $this->locales,
            $this->localePrefixes,
            $this->trailingSlash,
        );
    }

    /**
     * Compile every declared route table once, without matching a request or
     * instantiating controllers.
     *
     * Compilation stays lazy by default: call this explicitly in a diagnostic
     * or CI script when declarations should be checked eagerly. The existing
     * exceptions are not wrapped or aggregated, so the first invalid table
     * interrupts compilation. Custom resolvers are never executed; resolvers
     * declared by class name are not resolved from the container. A successful
     * compilation is idempotent because every table reuses its compiled
     * collection.
     *
     * This validates route table declarations only. Ambiguities detected at
     * url generation time, such as a route name shared with a claim, remain
     * generation-time failures.
     */
    public function compile(): void
    {
        foreach ($this->tables as $table) {
            $table->collection();
        }
        foreach ($this->claims as $claim) {
            $claim['table']->collection();
        }
        foreach ($this->resolvers as $resolvers) {
            foreach ($resolvers as $resolver) {
                if ($resolver instanceof TableResolver) {
                    $resolver->collection();
                }
            }
        }
    }

    /**
     * Actions owned by the explicit routing of a module: every controller
     * action appearing in its route table or in one of its claims. The
     * convention neither resolves nor generates a url for them.
     *
     * @return array<string,true> Canonical `controller::action` => true
     */
    private function ownedActions(string $id): array
    {
        if (!isset($this->ownedActions[$id])) {
            $owned = [];
            $tables = [];
            if (isset($this->tables[$id])) {
                $tables[] = $this->tables[$id];
            }
            foreach ($this->claims as $claim) {
                if ($claim['id'] === $id) {
                    $tables[] = $claim['table'];
                }
            }
            foreach ($tables as $table) {
                foreach ($table->collection()->targetedActions() as $target => $names) {
                    $owned[$target] = true;
                }
            }
            $this->ownedActions[$id] = $owned;
        }
        return $this->ownedActions[$id];
    }

    /**
     * Qualified names of the explicit routes targeting an action.
     *
     * @param class-string $controller
     * @return list<string>
     */
    private function namedRoutesFor(string $id, string $controller, string $action): array
    {
        $target = RouteCollection::canonicalTarget($controller, $action);
        $names = [];
        $tables = [];
        if (isset($this->tables[$id])) {
            $tables[] = $this->tables[$id];
        }
        foreach ($this->claims as $claim) {
            if ($claim['id'] === $id) {
                $tables[] = $claim['table'];
            }
        }
        foreach ($tables as $table) {
            foreach ($table->collection()->targetedActions()[$target] ?? [] as $name) {
                if ($name !== null) {
                    $names[] = $id . ':' . $name;
                }
            }
        }
        return array_values(array_unique($names));
    }

    // #endregion

    // #region Registration

    private function register(RouteScope $module): void
    {
        $id = $module->id();
        if (isset($this->modules[$id])) {
            throw new Ex("Two modules share the id '{$id}'");
        }
        $this->modules[$id] = $module;
        $this->namespaces[$module->getNamespace()] = $id;

        if ($module->isLocalized() && $this->locales === []) {
            throw new Ex("Module '{$id}' is localized but the application declares no locales");
        }
        if ($module->isLocalized() && !$this->localePrefixes) {
            throw new Ex(
                "Module '{$id}' is localized but locale prefixes are disabled: enable App::routing(localePrefixes: true) or remove localized()",
            );
        }
        if (!$module->isLocalized() && array_keys($module->getMount()) !== ['*']) {
            throw new Ex(
                "Module '{$id}' has mounts per locale ('"
                . implode("', '", array_keys($module->getMount()))
                . "')"
                . ' but is not localized: call localized() or mount a single segment',
            );
        }

        // The root is a normal mount: the module mounted on '/' answers
        // the urls that carry no prefix, whatever its PHP namespace.
        // A single module may own it.
        $mount = $module->getMount();
        $root = array_filter($mount, static fn(string $segment): bool => $segment === '/');
        if ($root !== [] && count($root) !== count($mount)) {
            throw new Ex("Module '{$id}' mixes the root mount '/' with url segments: mount '/' alone or segments alone");
        }
        if ($root === []) {
            foreach ($mount as $locale => $segment) {
                $this->mount($id, $locale, $segment);
            }
        } else {
            if ($this->defaultModule !== null) {
                throw new Ex("Module '{$id}' mounts '/' but '{$this->defaultModule}' already owns the root: a single module may do so");
            }
            $this->defaultModule = $id;
        }

        // Every routes() call feeds the same logical table: declarations share
        // one match space whatever the call they live in, and a 405 from the
        // table stays authoritative over the resolvers that follow. Custom
        // resolvers keep their priority around it; the convention last.
        //
        // The table keeps the position of its first routes() call, so at equal
        // priority the declaration order is the one the config.php reads as:
        // a custom resolver declared before routes() runs first, one declared
        // after it runs last.
        $entries = [];
        $sequence = 0;
        $tableSequence = null;
        $declaredTables = [];
        foreach ($module->resolvers() as $declared) {
            $resolver = $declared['resolver'];
            if ($resolver instanceof RoutesDeclaration) {
                $declaredTables[] = $resolver->declare;
                $tableSequence ??= $sequence++;
                continue;
            }
            $entries[] = [$declared['priority'], $sequence++, $resolver];
        }
        if ($declaredTables !== []) {
            $table = new TableResolver(
                static function (Routes $routes) use ($declaredTables): void {
                    foreach ($declaredTables as $declare) {
                        $declare($routes);
                    }
                },
                "route table of module '{$id}' (config.php)",
                $module->isLocalized(),
                $id,
                $this->localePrefixes,
            );
            $this->tables[$id] = $table;
            $entries[] = [TableResolver::PRIORITY, $tableSequence, $table];
        }
        if ($module->hasConventionRouting()) {
            $entries[] = [ConventionResolver::PRIORITY, $sequence, $this->convention];
        }
        usort($entries, static fn(array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $this->resolvers[$id] = array_map(static fn(array $e): ResolverInterface|string => $e[2], $entries);
    }

    private function mount(string $id, string $locale, string $segment): void
    {
        if ($segment === '' || $segment !== Str::decamelize($segment) || str_contains($segment, '/')) {
            throw new Ex("Module '{$id}' mount '{$segment}' must be a single lowercase url segment (eg: 'my-module')");
        }
        if ($this->localePrefixes && in_array($segment, $this->locales, true)) {
            throw new Ex("Module '{$id}' cannot be mounted on '{$segment}', it is a locale");
        }
        $taken =
            $this->mounts[$locale][$segment]
            ?? ($locale === '*' ? $this->takenInAnyLocale($segment) : $this->mounts['*'][$segment] ?? null);
        if ($taken !== null && $taken !== $id) {
            throw new Ex("Segment '{$segment}' is mounted by both '{$taken}' and '{$id}'");
        }
        $this->mounts[$locale][$segment] = $id;
    }

    private function takenInAnyLocale(string $segment): ?string
    {
        foreach ($this->mounts as $segments) {
            if (isset($segments[$segment])) {
                return $segments[$segment];
            }
        }
        return null;
    }

    private function registerClaims(RouteScope $module): void
    {
        $id = $module->id();
        foreach ($module->claims() as $claim) {
            if (!$module->isLocalized() && array_keys($claim['prefix']) !== ['*']) {
                throw new Ex(
                    "Module '{$id}' claims '"
                    . implode("', '", $claim['prefix'])
                    . "' per locale"
                    . ' but is not localized: call localized() or claim a single prefix',
                );
            }
            $table = new TableResolver(
                $claim['routes']->declare,
                "claim '" . implode("', '", $claim['prefix']) . "' of module '{$id}' (config.php)",
                $module->isLocalized(),
                $id,
                $this->localePrefixes,
            );
            foreach ($claim['prefix'] as $locale => $prefix) {
                $segments = RoutePath::segments($prefix);
                if ($segments === []) {
                    throw new Ex("Module '{$id}' cannot claim the root: declare its routes in the module mounted on '/'");
                }
                $owner = $this->takenInAnyLocale($segments[0]);
                if ($owner !== null && $owner !== $id) {
                    throw new Ex("Module '{$id}' claims '{$prefix}' inside the segment of module '{$owner}'");
                }
                $claimLocale = $locale === '*' ? null : $locale;
                foreach ($this->claims as $existing) {
                    $sameLocale = $existing['locale'] === null || $claimLocale === null || $existing['locale'] === $claimLocale;
                    if ($sameLocale && $existing['segments'] === $segments) {
                        throw new Ex("Prefix '{$prefix}' is claimed by both '{$existing['id']}' and '{$id}'");
                    }
                }
                $this->claims[] = ['id' => $id, 'locale' => $claimLocale, 'segments' => $segments, 'table' => $table];
            }
        }
    }

    /**
     * @param class-string<ResolverInterface> $class
     */
    private function resolveService(string $class): ResolverInterface
    {
        $resolver = $this->container?->get($class);
        if (!$resolver instanceof ResolverInterface) {
            throw new Ex("Resolver '{$class}' must implement " . ResolverInterface::class);
        }
        return $resolver;
    }

    private function redirect(ServerRequestInterface $request, string $remove, string $replace): RedirectException
    {
        return new RedirectException(RedirectUris::replaceSegment($request, $remove, $replace, $this->trailingSlash));
    }

    // #endregion
}
