# http and routing

## HTTP lifecycle

Kaly's request flow is:

```text
incoming
  -> routing
  -> routed
  -> route middlewares
  -> controller dispatcher
  -> outgoing
  -> commit
```

Use the layer that matches the concern.

### Incoming middleware

Use before routing for concerns such as:

- trusted proxy handling;
- request IDs;
- public/static files;
- truly global request filtering.

### Routed middleware

Use when the route must already be known:

- authentication;
- authorization;
- CSRF;
- route-aware rate limiting.

### Route middleware

Use route/group/module middleware for behavior attached to a particular route
or module area. HTTP policy belongs to routing: an action with its own policy
deserves an explicit route.

Explicit routing takes ownership of an action: once a controller action
appears in a route table, convention routing neither resolves nor generates a
URL for it. Custom resolvers claim nothing automatically.

### Outgoing middleware

Outgoing middleware transforms the final response.

Use it for concerns such as:

- security headers;
- response compression;
- response format transformations;
- headers that depend on the produced response.

Outgoing middleware uses `Kaly\Core\Middleware\OutgoingInterface`, not a
PSR-15 request stack. `always: true` also runs during recovery after outgoing
or commit failures, so it may see two responses for one request. Keep it
idempotent and free of side effects. If it throws, Kaly reports the failure
and preserves the response it received.

Do not use `onTerminate()` as a response transformation hook.

## Middleware ordering

Inside one middleware band, lower priorities run first.

Priority is ascending, then registration order.

For example, when both public files and sensitive-path rejection are enabled,
the file server must get a chance to serve an existing file before
`PreventSensitivePathAccess` rejects sensitive paths.

Do not assume that a larger priority means "earlier".

## Routing

Every URL belongs to one module. Inside that module, resolvers run by priority:
the explicit route table around `0`, custom resolvers at their configured
priority, and convention routing at `1000`. Convention routing is therefore the
final resolver only when no custom resolver uses a higher priority.

### Prefer the native convention for ordinary actions

Use convention routing when the URL does not need a specially designed shape.
Do not declare an explicit route merely to reproduce the URL the convention
already provides.

```php
namespace Shop\Controller;

use Kaly\View\View;
use Psr\Http\Message\ResponseInterface;

final class ProductsController
{
    public function __construct(
        private ProductRepository $products,
    ) {}

    // GET /shop/products
    public function index(): View
    {
        // ...
    }

    // GET /shop/products/edit/42
    public function edit(string $id): View
    {
        // ...
    }

    // POST /shop/products/edit/42
    public function editPost(string $id, EditProductInput $input): ResponseInterface
    {
        // ...
    }
}
```

Convention rules that matter:

- with convention routing enabled, public non-static controller methods are
  the HTTP surface; keep helpers `protected` or `private`;
- the URL names the base action (`/edit/42`), never the HTTP verb suffix;
- bare actions answer `GET` and `HEAD` only;
- writes must carry the HTTP suffix (`editPost`, `savePut`, `deleteDelete`);
- scalar action parameters come from route segments and are strictly coerced;
- object action parameters are programming errors diagnosed before segment
  consumption: move services or context objects to the constructor; a valid
  sibling HTTP variant still produces `405`, while the invalid signature is
  reported when no valid variant can consume the URL;
- at most one trailing `RequestInput` carries query string and parsed body;
- an action owned by explicit routing has no conventional URL.

Prefer constructor injection even in conventional controllers. Controllers are
created per request and may also receive the PSR-7 request or `HttpContext`.

### Explicit routes, custom resolvers and the convention

Choose the simplest mechanism that expresses the contract:

1. convention routing for ordinary controller/action URLs;
2. explicit route tables for intentionally designed URLs and route-specific
   HTTP policy;
3. custom resolvers for runtime or domain-backed routing, such as CMS pages.

Use explicit routing when the URL layout itself is a designed contract, when
methods or middleware differ per route, or when the action must not remain
reachable conventionally. A route declaration takes ownership of its action:
the convention neither resolves nor generates a URL for it.

Do not introduce a custom resolver merely to emulate a catch-all controller.
A resolver returning no route means "not mine"; the next resolver may run.
A method mismatch for a known route is authoritative: preserve `405` rather
than falling through and reinterpreting the URL elsewhere.

For diagnostics, the concrete `Router` exposes `describe()` (a serializable
snapshot of mounts, namespaces, module middlewares, effective resolver order,
table routes and claims filtered to their accessible locale) and
`compile()` (explicit compilation of every declared table). They are not on
`RouterInterface`; check `instanceof Router` in application tooling. Neither
executes custom resolvers or instantiates controllers, and normal requests keep
lazy per-entry-point compilation. Use `compile()` in CI when invalid tables
must fail before the first request.

### Module routing files and middleware

A module is discovered because it has `config.php`; it may also have an
optional `routes.php`, loaded after `config.php`:

```php
// modules/Shop/routes.php
use Kaly\Core\ModuleConfig;
use Kaly\Router\Routes;
use Shop\Controller\CartController;
use Shop\Middleware\ShopAreaMiddleware;

return static function (ModuleConfig $module): void {
    $module
        ->mount('shop')
        ->middleware(ShopAreaMiddleware::class)
        ->routes(static function (Routes $routes): void {
            $routes->get('/cart', [CartController::class, 'index'])->name('cart');
        });
};
```

`routes.php` receives the module only, never the DI definitions. Type both
`config.php` and `routes.php` closures with `Kaly\Core\ModuleConfig`: it is the
configuration-phase surface; the frozen post-loading module is framework read
model, with the router consuming it as a `RouteScope`. When `routes.php` exists,
all module routing belongs there: `mount()`, `localized()`, `routes()`,
`claim()`, `resolver()`, `withoutConventionRouting()` and module middleware.
`config.php` then declares services. Without `routes.php`, keep
small routing declarations in `config.php`. A module routed only by convention
may declare no routes at all.

Module middleware covers the module's tables, claims and conventional routes.
Middleware runs outermost first immediately before the controller: module,
then table groups, then route. An action with its own HTTP policy deserves an
explicit route; a policy for the whole module belongs on `$module->middleware(...)`.

## Canonical URLs

Kaly canonicalizes only what the application configures via
`App::routing(TrailingSlash, localePrefixes)` (defaults: `Preserve`, no
prefixes). The recommended profile is `App::default()` (`Remove` with locale
prefixes); `routing(Add, localePrefixes: true)` is the explicit legacy choice.

Depending on the configured route/module this includes behavior such as:

- trailing slashes (`Add`/`Remove`; `Preserve` never redirects);
- canonical controller/action spelling;- lowercase locale prefixes (prefix strategy only);
- locale-prefix rules (prefix strategy only);
- default-locale home normalization (prefix strategy only).

`url()` and `urlFor()` always produce the canonical form of the policy: a
generated URL matches its route directly, without a canonicalization
redirect.

`APP_LOCALES` describes i18n, never a URL topology. `localized()` means a
module participates in locale-prefix routing; translated route paths without
prefixes match by path instead. A `/{locale}/...` topology of the
application's own design reads the placeholder through the explicit
`RouteLocale` middleware, never through implicit consumption.

Do not weaken the configured canonicalization merely to preserve an old
site's URL scheme.

When migrating an existing site, keep historical URLs with explicit redirects.

## 404 and other application error pages

Do not implement a generic application 404 as the last route or a catch-all
resolver merely to render an HTML page.

Routing should still fail normally.

For production HTML error pages, bind `Kaly\Core\ErrorViewInterface` and return
a `Kaly\View\View`, or `null` to keep the standard response. Kaly's
`ViewResponder` supplies the same reserved helpers as a controller view and
preserves the original error status and headers. Explicit HTTP bodies/formats,
JSON clients and debug pages take precedence. A failing error template is
logged and falls back to the standard response without recursive rendering.

If routing failed before resolving a locale, `LocaleResolver` negotiates from
the request attribute, Accept-Language and application default; an unmatched
locale-prefixed URL alone does not set the locale.

Use `Kaly\Http\ExceptionHandlerInterface` or a decorator for broader error
conversion, such as mapping domain failures to HTTP errors.

Preserve:

- the original HTTP status;
- required response headers;
- JSON/problem responses for clients that request JSON;
- debug behavior where appropriate.

Domain errors should be translated to HTTP at the application/HTTP boundary,
not inside the domain.

## Static files and downloads

Production static files should normally be served by the web server or CDN.

Kaly's file-serving facilities are useful for development and controlled file
responses.

`FileResponseFactory` uses `ContentType::forFile()` for deterministic web MIME
types, including CSS and JavaScript on Windows. `Fs::contentType()` remains a
generic fileinfo-based filesystem helper; keep HTTP MIME policy in the HTTP
layer rather than changing that helper.

For private downloads:

1. resolve the requested domain resource;
2. perform the application's authorization check;
3. pass the already-authorized storage path to `FileResponseFactory`.

Never pass raw user-provided filesystem paths to the file response factory.

If static file serving behaves incorrectly, fix or configure the file-serving
layer rather than adding broad response middleware as a workaround.

## Assets

Use Kaly's asset facilities when the application has adopted them.

Do not assume module source assets are production-public.

Development serving and production publishing are distinct concerns.

Generate asset URLs through the provided asset helper rather than manually
constructing `/assets/...` paths when the application uses Kaly assets.

Register package asset directories with `App::addAssetSource()` before boot.
Do not rebind `AssetSources` merely to add one package namespace: that replaces
the application and module sources, and Kaly rejects combining that custom
replacement with additive contributions.
