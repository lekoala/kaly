---
layout: default
title: Routing
nav_order: 7
---
# Routing

> Every url belongs to exactly one module, which resolves it alone

To know how `/boutique/...` behaves, open `modules/Shop/routes.php` if it exists,
`modules/Shop/config.php` otherwise: that is where the module declares its mount, its
routes, its claims, its resolvers and whether it is localized (see
[routes.php](modules.md#routesphp)). There is no global route file.

`APP_LOCALES` describes the i18n languages, never a url topology. Url prefixes
and the trailing-slash policy are configured explicitly, before boot:

```php
use Kaly\Router\TrailingSlash;

$app->routing(TrailingSlash::Preserve, localePrefixes: false);
```

The defaults are `Preserve` (no slash redirect) and no locale prefixes: the
framework canonicalizes nothing the application did not ask for. The
recommended profile is `App::default()` (`Remove` with locale prefixes); to
keep legacy urls, use `routing(TrailingSlash::Add, localePrefixes: true)` explicitly.

## How a url is resolved

```text
/shop/cart/add/42
 �         ��� resolved by the Shop module, and the Shop module only
 ��� entry point: claim (longest prefix) > mount > default module
```

1. **Locale prefix (opt-in).** With `routing(localePrefixes: true)`, a leading
   locale segment is consumed for modules declaring `localized()`. The first
   locale is the default one. Without prefixes, every segment belongs to
   routes, mounts and claims — including a segment that happens to look like
   a locale.
2. **Entry point.** A claimed prefix wins (the longest one first). Otherwise the first
   segment is looked up among the module mounts. Otherwise the url belongs to the
   default module, the one mounted on `/`, which answers without prefix.
3. **Module resolvers.** The module resolves what is left with its resolvers, by
   priority (lowest first, then declaration order). The first one returning a route
   wins; one returning `null` hands over to the next. Nothing else is looked at: a
   module never sees the urls of another one.

Resolving a request therefore costs one lookup plus the resolvers of a single module,
whatever the size of the application.

## Mounts

Every module is mounted under its decamelized folder name (`modules/Shop` answers on
`/shop/...`). A module chooses its segment; with locale prefixes enabled, one
per locale if it wants:

```php
return static function (ModuleConfig $module): void {
    $module->mount('boutique');
    // or, with routing(localePrefixes: true):
    $module->mount(['fr' => 'boutique', 'en' => 'shop'])->localized();
    // or own the root (a single module may do so)
    $module->mount('/');
};
```

A segment is mounted once: two modules claiming it fail at boot, and two modules
mounting `/` fail at boot. A non canonical
spelling (`/Shop/`, `/SHOP/`) redirects to `/shop/`.

## Resolvers

| Resolver | Priority | Declared with |
| --- | --- | --- |
| route table | 0 | `$module->routes(fn(Routes $routes) => ...)`, once or several times: every call feeds the same table |
| custom resolver | 0 | `$module->resolver(PageResolver::class, priority: 500)` |
| convention | 1000 | implicit, removed with `$module->withoutConventionRouting()` |

The route table declares reachability **explicitly**, so prefer it for the
actions that matter: each route makes an action's url and policy visible. The
convention is the convenience layer above it. While it is on, a controller's
public methods are its conventional actions, and that is the only reason PHP
visibility becomes HTTP reachability — it is on by default, and a module drops
it with `$module->withoutConventionRouting()`.

### The route table

Paths are relative to the module entry point: in a module mounted on `shop`, `/cart`
answers on `/shop/cart/`.

```php
$module->routes(function (Routes $routes): void {
    $routes->get('/produit/{slug}', [ProductController::class, 'show'])
        ->name('product')
        ->where('slug', '[a-z-]+');

    // One path per locale
    $routes->get(['fr' => '/a-propos', 'en' => '/about'], [ContactController::class, 'index'])->name('contact');

    $routes->prefix('/admin')->middleware(StaffOnly::class)->group(function (Routes $routes): void {
        $routes->get('/orders', [OrderController::class, 'index']);
    });
});
```

A route that answers `GET` answers `HEAD` too, unless a route declares `HEAD`
itself: that one wins whatever the declaration order. A `405` lists `HEAD` with `GET`.

```php
$routes->get($path, $handler);   // post, put, patch, delete
$routes->map(['PUT', 'PATCH'], $path, $handler);

$route->name('product')->where('id', '\d+')->middleware(Auth::class)->default('tab', 'info')->priority(10);
```

Handlers are `[Controller::class, 'action']`, `Controller::class` (for `__invoke`) or
`'Controller::action'`. A declaration never makes a method executable: it must be an
admissible action (public, non-static, non-magic except `__invoke`).

Rules, checked when the table is compiled (on its first use, at match or
generation time — only mount and claim conflicts fail at boot):

- **Collisions fail.** Two routes with an equivalent path (placeholder names erased),
  overlapping methods and the same priority throw. Different priorities are an
  explicit choice.
- **Names are unique** across the table and the claims of the module: a
  duplicate within the table fails at compile time, a name shared with a claim
  fails when the url is generated.
- **A 405 is authoritative.** A path the table knows for other methods only is a
  `405`: custom resolvers and the convention never get a chance to reinterpret it.
- **Defaults are generate-only.** Every placeholder matches literally; a default only
  fills a missing parameter when generating an url.
- **Action arguments are route arguments.** A route parameter must be a placeholder
  or a declared default; at most one trailing `RequestInput` is built from the
  request and consumes no placeholder. Any other object parameter, a required
  scalar without a placeholder or default, or a placeholder no action parameter
  accepts is a declaration error when the table compiles, never a silent 404.

The table is compiled on its first use and kept in memory: a request only pays for
the module it reaches, and a worker pays once. Kaly never writes a route cache.

### Inspecting and compiling routes

The concrete `Router` exposes two diagnostic operations. They are deliberately
outside `RouterInterface`: a replacement router never has to implement inspection.
With the default router, `Router::class` is registered as an alias of the same
container instance — an application-owned `Router::class` service or configuration
always wins. Looking up `RouterInterface` remains the correct diagnostic
pattern because it inspects the router the application actually configured.

```php
use Kaly\Router\Router;
use Kaly\Router\RouterInterface;

$router = $app->container()->get(RouterInterface::class);

if ($router instanceof Router) {
    $router->compile();

    echo json_encode(
        $router->describe(),
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES,
    );
}
```

`describe()` returns a serializable snapshot of the routing declaration: the
default module, locales, locale-prefix and trailing-slash policies, module mounts,
namespaces and module middlewares, the effective resolver order of each module,
explicit table routes, and claimed prefixes. A localized claim lists only the
routes actually accessible under its prefix: the entries of its locale plus the
locale-independent ones. Paths stay local to their entry point; mounting and
locales are separate data, so inspection never reimplements url generation.
Custom resolvers are reported by class without being resolved from the container
or executed.

`compile()` eagerly compiles every declared table through the same lazy
compilation path as matching and generation. It is idempotent after success,
stops at the first existing exception, and instantiates no controller. A
successful compile validates table declarations, action signatures and middleware
classes; it does not execute dynamic resolvers, enumerate conventional urls, or
prove every url generation (some name ambiguities with claims are still detected
only when generating).

Neither operation changes normal production routing costs: tables remain lazy
unless the diagnostic is called. See the [routing inspection recipe](recipes/routing-inspection.md)
for an application-owned `bin/routes.php` supporting a readable list,
`--json` export and `--check` CI verification.

### The convention

The last resolver of every module maps `controller/action/params`:

```text
/shop/                  Shop\Controller\IndexController::index()
/shop/cart/             Shop\Controller\CartController::index()
/shop/cart/add/42/      Shop\Controller\CartController::add(42)
```

- The segment names the action, the HTTP method picks its variant. A trailing verb
  (`Get`, `Post`, `Put`, `Patch`, `Delete`, `Head`, `Options`) is always a suffix,
  never part of the url:

  | Request | Action |
  | --- | --- |
  | `GET /cart/add/` | `addGet()` or `add()` |
  | `HEAD /cart/add/` | `addHead()`, else `addGet()` or `add()` |
  | `POST /cart/add/` | `addPost()` |
  | `POST /cart/` | `indexPost()` |

  The order is a lookup, never a tie-break: `addGet()` and `add()` cannot coexist.
  A bare name (`add`, `index`, `__invoke`) is a read: it answers `GET` and `HEAD`
  only, a write always names its verb. When another verb's variant would match the
  url, its signature taking the remaining segments, the request is a `405` with an
  `Allow` header; otherwise a `404`. `/cart/add-post/` is not an alias of `addPost()`:
  a name that really ends with a verb takes a suffix, `lastPostGet()` answers
  `GET /cart/last-post/`. Declaring both `show()` and `showGet()` is an error: both
  would answer `GET`.
- Remaining segments are the action parameters, and only url segments. They are
  coerced strictly: a value that does not fit an `int`/`float`/`bool` parameter does
  not match (404). A variadic `...$rest` takes every remaining segment; extra
  segments otherwise do not match.
- One trailing `Kaly\Http\Input\RequestInput` parameter is built from the query string and
  the body, and consumes no segment (see [Request input](input.md)). Any other
  object parameter is a programming error diagnosed before the segments are
  consumed: move the service or context object to the constructor. Unlike an
  invalid scalar segment, this is not a routing `404` and does not fall through
  to a later resolver. When another HTTP method is requested, a valid sibling
  variant still produces a `405`; the invalid signature is reported when no
  valid variant can consume the url.
- One canonical url per action, spelled after the declared method name:
  `typedInt()` is `/cart/typed-int/`. `/index/`, `/cart/index/` and other spellings
  (`/Cart/`, `/cart/typedInt/`) redirect. `/index/index/param/` is allowed.
- Public methods only, inherited and trait methods included: keep helpers and setters
  `protected`. Magic methods other than `__invoke` are never exposed.
- The convention never exposes an action owned by explicit routing: once an
  action appears in a route table, only its explicit urls answer (see
  [Route middlewares](#route-middlewares)).

An invokable controller uses the controller path followed directly by its
arguments: `SlugController::__invoke('hello')` has the conventional url
`/slug/hello`. `urlFor(SlugController::class, ['hello'])` generates that same path.
`__invoke` is never an action segment; `/slug/__invoke` passes the literal string
`'__invoke'` as its first argument. For an invokable `IndexController`, the root
path is used without arguments, and `/index/{argument}` identifies its arguments.

### A custom resolver

A resolver decides at runtime whether it knows the url, like pages stored in a
database (SilverStripe's `ModelAsController`):

```php
final class PageResolver implements ResolverInterface
{
    public function __construct(private PageRepository $pages) {}

    public function resolve(RouteRequest $request): ?Route
    {
        $segments = array_map(RoutePath::decode(...), $request->segments);
        $page = $this->pages->findByPath(implode('/', $segments));
        if ($page === null) {
            return null;    // not mine: the next resolver tries
        }
        // The page reaches the controller constructor: PageController(Page $page)
        return $request->route($page->controllerClass(), 'index', bindings: ['page' => $page]);
    }
}

$module->resolver(PageResolver::class, priority: 500); // after the table, before the convention
```

`RouteRequest` carries the remaining `segments`, the consumed `prefix`, the module
namespace and the `locale`. A resolver given as a class is resolved from the
container: it is a shared service, keep it free of per-request state.

The `segments` are raw: still percent-encoded, split on `/` before any
decoding. Decode each one with `RoutePath::decode()`, as the table and the
convention do after matching, so that an encoded slash (`%2F`) stays inside its
segment.

A resolver decides whether an url exists, it never enumerates them: the router
cannot generate the url of a CMS page. Generation belongs to an application
service that knows where the module is mounted, and encodes each segment with
`RoutePath::encode()`, the counterpart of `decode()` that also refuses `.` and
`..` (see [Generating urls](#generating-urls)):

```php
final readonly class PageUrlGenerator
{
    // The Pages module is mounted on the root
    public function page(Page $page): string
    {
        $segments = RoutePath::segments($page->path);
        return '/' . implode('/', array_map(
            static fn(string $segment): string => RoutePath::encode($segment, "the url of page '{$page->path}'"),
            $segments,
        ));
    }
}
```

## Claims

A module can own a path outside of its segment, with its own table. Paths of the
table are relative to the claimed prefix:

```php
$module->claim(['fr' => '/actualites', 'en' => '/news'], function (Routes $routes): void {
    $routes->get('/', [NewsController::class, 'index'])->name('news');
});
```

Claims are explicit on purpose, and checked at boot: two claims on the same prefix,
or a claim inside the segment of another module, fail. The root cannot be claimed:
it belongs to the module mounted on `/`, declare its routes there.

A claim is an **island with its own table**, not a second mount: below the claimed
prefix the module resolves with that table only. Its custom resolvers and its
convention do not run there. Declaring the same routes again through
`$module->routes()` covers both the mounted and the claimed urls in one place, so
this only matters when a module wants a genuinely different table for a path it
does not own.

## Locales

The locales belong to the application, the locale prefix to an explicit router
strategy: `localized()` means the module participates in locale-prefix
routing, which additionally requires `routing(localePrefixes: true)`. A
`localized()` module with prefixes disabled (or without declared locales)
fails at boot.

With prefixes enabled:

```php
$module->localized();   // its urls carry the locale: /fr/boutique/, /en/shop/
```

- A localized module requires its locale: `/boutique/` redirects to `/fr/boutique/`
  (the home page `/` is the exception). This holds with a single application
  locale too.
- A module that is not localized refuses it: `/fr/api/` redirects to `/api/`.
- Locales stay coherent: with prefixes enabled, a mount, a claim prefix or route paths per locale
  require `localized()`, and `localized()` requires the application to declare
  locales. Anything else fails at boot (mounts, prefixes) or when the table
  compiles (paths).
- `/fr/` alone, with `fr` the default locale, redirects to `/`.
- The locale prefix is lowercase: `/FR/boutique/` redirects to `/fr/boutique/`.
- The locale explicitly chosen by the routing wins over the one of a
  middleware and over the `Accept-Language` negotiation (see [i18n](i18n.md)).
  The default locale attached to a route is not a choice and never blocks
  negotiation.

Without prefixes, translated paths stay usable wherever their full paths
distinguish the languages — no prefix is consumed or added:

```text
/medecins/    (fr)
/artsen/      (nl)
```

Each variant matches by path and reports its locale in `Route::locale`;
generation stays symmetric with matching. This is distinct from `localized()`:
translated paths describe routes that exist in several languages, while
`localized()` opts into the prefix strategy.

An application that designs its own `/{locale}/...` topology keeps prefixes
disabled and reads the placeholder with the explicit `RouteLocale` middleware
(Core, routed band), which projects the parameter onto the request locale
before the controller — a supported value applies, an unsupported one is a
404:

```php
use Kaly\Core\Middleware\RouteLocale;

$routes->get('/{locale}/consultations', [ConsultController::class, 'list'])
    ->middleware(RouteLocale::class);
```

The placeholder stays an ordinary action argument; `{locale}` is never
reserved globally.

## Generating urls

Route names are local to their module and qualified from the outside:

```php
$router->url('shop:product', ['slug' => 'velo']);          // /fr/boutique/produit/velo/
$router->url('shop:product', ['slug' => 'bike'], 'en');    // /en/shop/product/bike/
$router->url('contact');                                   // the default module may omit its prefix
$router->url('shop:product', ['slug' => 'velo', 'ref' => 'home']); // extra params become the query string

$router->urlFor([CartController::class, 'add'], [42]);    // conventional url: /fr/boutique/cart/add/42/
```

(Examples above with `routing(TrailingSlash::Add, localePrefixes: true)`; with
`Preserve` the same urls generate without a trailing slash, and without
prefixes no locale segment is added.)

Without a locale, urls are generated for the default locale. Generating an url
for a locale the route (or the module mount) has no variant for fails instead
of producing an url no route would match. `urlFor()` on an action owned by
explicit routing fails the same way and points at the route name, instead of
producing a conventional url no route answers.

Path parameters are percent-encoded, so slashes, spaces or accents survive the
round trip. A value that is exactly `.` or `..` fails instead: clients remove
dot segments from urls (even encoded as `%2E`), so the url would reach another
resource. `.env` or `article.html` are ordinary values, and a query string
parameter is never a path segment.

Within a request, the context generates for the request locale — no need to
pass it around:

```php
$ctx->url('shop:product', ['slug' => 'velo']);   // /en/... when the request runs in English
$ctx->urlFor([CartController::class, 'add'], [42]);
```

A controller redirects with `$this->redirectToRoute('shop:product', ['slug' => $slug])`
(303 by default), generated for the request locale just like `$ctx->url()`.

Templates get the same generator as `$url`, alongside the `$i18n` translator
(both are reserved: a view datum under either name is overridden):

```html
<a href="<?= $url('shop:product', ['slug' => $slug]) ?>">...</a>
<a href="<?= $url->for([CartController::class, 'add'], [42]) ?>">...</a>
```

`$url(...)` generates a named route; `$url->for(...)` generates the
conventional url of a controller action. Both use the locale captured for the
render.

## Route middlewares

A route, a group or a module may carry middlewares. The framework runs them right
before the controller, at the end of the routed band:

```text
incoming -> routing -> routed -> [route middlewares] -> dispatcher
```

```php
$routes
    ->prefix('/admin')
    ->middleware(StaffOnly::class)
    ->group(function (Routes $routes): void {
        $routes->get('/orders', [OrderController::class, 'index']);
        $routes->delete('/orders/{id}', [OrderController::class, 'delete'])
            ->middleware(AuditTrail::class);
    });
```

- **Order is outermost first**: module, then table groups and route. A middleware
  declared at several levels runs once, at its outermost place.
- **A declared middleware always runs, or fails loudly.** An unknown class, or a
  class that is not a PSR-15 middleware, throws when the table is compiled: on
  first use, at match or generation time, or at first match for the convention.
  An ignored auth middleware would be an open door.
- The effective list is `$ctx->route->middlewares`, and each one that entered is
  traced on the context like any other middleware.

HTTP policy belongs to routing: a route exposes a controller **and** declares
the middlewares required to reach it. A policy that belongs to one route lives
on that route; a policy for a whole area lives on the module
(`$module->middleware(...)`), which covers its tables, its claims and its
convention. An action with its own policy deserves an explicit route.

**Explicit routing takes ownership of an action.** Once a controller action
appears in a route table, convention routing neither resolves nor generates a
url for it — a protected table url can never leak through a conventional one.
Ownership compares the canonical action identity, whatever letter case the
declaration used, and a refused conventional url is never reinterpreted
through another action or the index fallback.
`urlFor()` on an owned action fails and points at the route name instead of
guessing which explicit route was meant. Custom resolvers claim nothing
automatically: a dynamic resolver that changes the reachability or the policy
of controller actions belongs in a module without convention routing, or relies
on module-level middleware.

Keep the layers apart: the router decides what is exposable, a routed middleware
decides whether the actor may enter, and the use case or domain policy decides whether
the actor may operate on that specific object — so CLI or internal callers cannot
bypass HTTP-level checks.

## Trailing slash

The policy is explicit, via `Kaly\Router\TrailingSlash`:

- `Add`: urls end with a slash, other spellings redirect (query string kept).
- `Remove`: urls carry no trailing slash, other spellings redirect. `/` never
  redirects.
- `Preserve` (default): both spellings match, nothing redirects; generation
  keeps the declared spelling (conventions generate without a slash, except
  the root). `Preserve` never declares `/foo` and `/foo/` as two different
  resources: such a collision fails when the table compiles.

In short: `App::create()` is neutral (`Preserve`), `App::default()` is the
recommended profile (`Remove` with locale prefixes), `routing(Add, localePrefixes: true)` is
the explicit legacy choice.

`TrailingSlash` is a bidirectional contract, not just an inbound redirect
policy: `url()` and `urlFor()` always produce the canonical form of the
policy, so a generated url matches its route directly, without a
canonicalization redirect. `/` is the fixed point in every policy.

There is no file-like exception: with `Add`, an application route declared as
`/sitemap.xml` canonicalizes to `/sitemap.xml/`, like any other route.

## Migrating an existing site

Kaly canonicalizes only what the application configures (`App::routing()`):
trailing slashes, lowercase locale prefixes and the default-locale prefix
removal redirect when their policy is enabled, never otherwise. When
porting a site whose public urls must be preserved for search engines, pick
the policy closest to the legacy scheme and declare the remaining old urls
explicitly. An incoming middleware (running before routing) throws a
`RedirectException` for a legacy path:

```php
use Kaly\Http\Exception\RedirectException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class LegacyRedirect implements MiddlewareInterface
{
    /** @param array<string, string> $map */
    public function __construct(private readonly array $map)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $path = $request->getUri()->getPath();
        if (isset($this->map[$path])) {
            throw new RedirectException($this->map[$path], RedirectException::MOVED_PERMANENTLY_REDIRECT);
        }

        return $handler->handle($request);
    }
}

$app->middleware->incoming(new LegacyRedirect([
    '/ancien-chemin' => '/nouveau-chemin/',
    '/fr/tarifs' => '/tarifs/',
]));
```

A `301` is a permanent move, so the canonical url is the one indexed; prefer a
temporary `302` while the mapping is still being validated.



Explicit routes are ordered by priority descending, then by the number of fully
static segments descending, then by the number of placeholders ascending.
Declaration order breaks ties. Placeholder names and regex lengths never affect
precedence. Static path characters are literal; only `where()` constraints are
regular expressions, validated when the table compiles.
