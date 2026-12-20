---
layout: default
title: App
nav_order: 2
---
# App

> Application lifecycle and request kernel

## Usage

A kaly app is created from the entry file with the base directory that contains the
conventional folders (`modules/`, `public/`, `resources/`, `data/`, `temp/`, see `Kaly\Core\Paths`):

```php
<?php
// public/index.php
require __DIR__ . '/../vendor/autoload.php';

Kaly\Core\App::default(dirname(__DIR__))->run();
```

`default()` is the recommended Kaly application profile (`Remove` with locale
prefixes); `create()` is the neutral building block (`Preserve`, no prefixes)
for applications mastering their own topology. `run()` boots the app, builds the request from the PHP globals, handles it and emits the
response. A failure during boot still produces a proper 500 (with details in debug mode).

The app loads `.env.local` before `.env` in the base directory, preserving existing
environment values. Missing files are skipped. Set `IGNORE_DOT_ENV=1` to skip both.
Version `.env` with safe defaults:

```
APP_DEBUG=false
APP_TIMEZONE=UTC
APP_SECRET=
```

Keep secrets and development overrides such as `APP_DEBUG=true` in `.env.local`,
which should be ignored by Git. See [Env variables](#env-variables).

`APP_SECRET` is only read when something resolves `Kaly\Crypto\Secret`; see
[Security](security.md#application-secret-and-signatures).

## PSR-7 implementation

The core only depends on the PSR interfaces: `composer require` a PSR-7 implementation
and Kaly binds its PSR-17 factories. Nyholm is recommended; Guzzle, Laminas Diactoros and
HttpSoft are discovered as well. If your project already ships one of these, use that
instead of adding Nyholm. An explicit binding always wins over discovery.

```bash
composer require nyholm/psr7
```

## App and Kernel

Boot and request handling are split in two objects:

- `Kaly\Core\App` — env, paths, modules, definitions, container, injector, hooks and the
  middleware configuration; `boot()` builds everything once. `handle()` and `run()` boot
  the app when needed.
- `Kaly\Core\Kernel` — internal plumbing: a stateless PSR-15 `RequestHandlerInterface`.
  It creates the [HttpContext](http-context.md) of the cycle, delegates to the pipeline,
  runs the outgoing phase, commits the session and cookies, and maps exceptions to
  responses. Applications never construct it: they call `App::handle()` or `App::run()`.

Because the kernel holds no per-request state, the same app can handle many requests,
which makes worker setups (RoadRunner, Swoole, FrankenPHP...) straightforward.
Everything that belongs to a single cycle lives in its context instead:

```text
one request -> one context -> the whole cycle -> one response
```

See [Runtime](runtime.md) for the rules this relies on: Kaly is an HTTP
framework, not an execution runtime.

## Application paths

`Kaly\Core\Paths` describes the conventional application directories. Its methods
return the current directory without arguments and accept optional path segments:

```php
$paths->base();                         // the application base
$paths->data('blog.sqlite');
$paths->public('uploads', 'avatar.png');
$paths->temp('cache');
$paths->resources('lang', 'fr.json');
```

The non-public content directories have distinct lifetimes:

- `resources()` contains files provided by the application, such as translations;
- `data()` contains persistent data produced by the application, such as SQLite databases;
- `temp()` contains disposable runtime data, such as caches and debug logs.

Infrastructure services receive `Paths` by constructor. A module `config.php`
runs before the container binding exists, so it reads the same object through
`$module->paths()` instead. `Paths` only builds paths: use `Paths::ensureAll()`
for the conventional directories or `Fs::ensureDir()` at the call site when a
specific directory must exist.

## PHP error handling

By default, `boot()` owns PHP's global error handling: it sets
`error_reporting(E_ALL)`, adjusts `display_errors` and
`display_startup_errors`, and installs a handler that turns warnings and
notices into exceptions. `shutdown()` restores the previous values.

A host runtime or another framework that already owns those globals can opt out:

```php
$app = App::create($root)->errorHandling(false);
```

Kaly then leaves `error_reporting`, `display_errors`,
`display_startup_errors` and the installed handler untouched, during boot and
at shutdown. This is the right choice when several applications share one
process or when a worker runtime installs its own handler: one owner per
process. The default stays unchanged.

If a boot fails, an app that opted out leaves the host handler in place; an app
that owns the handler keeps it until `shutdown()`, so `App::run()` can still
render the failure. A runtime that owns error handling should call `handle()`
and let the exception reach its own handler instead of relying on `run()`.

## Workers

Since the boot happens only once, a worker (FrankenPHP, RoadRunner) has a minimal
overhead per request. See [Runtime](runtime.md#worker-mode) for the entry points.

## Bootstrap

`boot()` will:

- configure error handling and, in debug mode, ensure the conventional directories exist;
- discover modules by `config.php` and run each config and optional `routes.php`;
- build the definitions (modules, then framework defaults, then `configure()` hooks),
  the DI container and the injector;
- build the router from the modules;
- build the request kernel.

The container is locked once booted: `configure()`, `onBoot()` and `debug()` must be
called before. Middlewares are also configuration: register them before `boot()` or
in an `onBoot()` hook, since the registry locks when boot finishes. Request hooks
(`onError()`, `onTerminate()`) can still be added afterwards.

## Hooks

Everything that happens around a request is a middleware. Hooks only cover what a
middleware cannot see, and they are typed methods, not string ids:

| Hook | Receives | Runs |
| --- | --- | --- |
| `configure()` | `Definitions` | once, after the modules and the framework defaults, before the container snapshot |
| `onBoot()` | `App` | once, when the app is booted |
| `onError()` | `Throwable`, `HttpContext` | on generic errors (HTTP exceptions are expected and skipped) |
| `onTerminate()` | `HttpContext` | at the end of every cycle, `$ctx->response` is available |

```php
$app = App::create(dirname(__DIR__))
    ->configure(fn(Definitions $di) => $di->rebind(LoggerInterface::class, new FileLogger('app.log')))
    ->onError(function (Throwable $e, HttpContext $ctx): void {
        // report to your error tracker
        myTracker()->report($e, [
            'route' => $ctx->hasRoute() ? $ctx->route->controller : null,
            'middlewares' => $ctx->middlewares,
        ]);
    });
```

A failing hook never masks the cycle: a broken error hook is recorded on the context
(`$ctx->callbackErrors`), a broken terminate hook is reported as an error.

## Using middlewares

Native request-stage measurements are opt-in with `$app->profiling()`,
independently of debug mode. Each cycle owns its profile on
`$ctx->profile`. Enable final HTTP export with
`$app->profiling(serverTiming: true)`. See the
[Server-Timing recipe](recipes/server-timing.md) for boundaries, HTTP export
and logging from terminate hooks.

Middlewares are resolved from the container and are not a free list: kaly has a fixed
request flow with a routing step in the middle, and a middleware is registered in one
of the phases around it. A middleware resolved from a class string is an
application-scoped service: the same instance may handle sequential or concurrent
requests, so it must be safe to re-enter. Keep request-specific state in local
variables, the PSR-7 messages or the [HttpContext](http-context.md), never in a
middleware property.

```text
incoming -> routing -> routed -> route middlewares -> dispatcher -> (kernel) -> outgoing -> commit
```

- **incoming** runs before anything is routed: trusted proxies, request id, static
  files, global rate limits...
- **routing** is a structural step of the framework, not a configurable middleware. It
  matches the route and resolves the locale.
- **routed** runs with a route already known: auth, authorization, CSRF, per route
  rate limits (see the [rate limiting recipe](recipes/rate-limiting.md))...
- **route middlewares** are the ones declared on a route, a group or a module,
  see [Routing](routing.md).
- **outgoing** runs *on the response*, once the whole cycle produced one, whatever its
  origin (happy path, short-circuit, kernel-built error): webp conversion, compression,
  cache headers...

```php
$app = App::create(dirname(__DIR__));
// TrustedProxy is bundled (see security.md), the others are example
// names: ship your own PSR-15 implementations.
$app->middleware()
    ->incoming(TrustedProxy::class)
    ->incoming(RequestId::class)
    ->routed(AuthMiddleware::class, priority: 100)
    ->routed(RateLimitMiddleware::class, priority: 200)
    ->outgoing(WebpResponse::class)
    ->outgoing(SecurityHeaders::class, always: true);
```

Ordering is deliberately simple: the phase order is fixed, and inside a phase
middlewares run by ascending priority, then by registration order. There is no
`before()` / `after()` / `requires()` dependency graph to reason about — if a
middleware needs the route, it belongs in the routed band.

The two bundled middlewares illustrate the rule: `FileServer` must run *before*
`PreventSensitivePathAccess`, since the latter rejects sensitive paths (`.env`,
`.git`, executable source files) with a `404`. Dotted application routes such as
`/sitemap.xml` or `/robots.txt` pass through. Registration order alone would not
be enough, because both sit in the incoming band: give `FileServer` a lower priority.

```php
use Kaly\Http\Middleware\FileServer;
use Kaly\Http\Middleware\PreventSensitivePathAccess;

$app->middleware()
    ->incoming(FileServer::class, priority: -100)
    ->incoming(PreventSensitivePathAccess::class);
```

Conditions are expressed on the [HttpContext](http-context.md), so a routed condition
can read state that has already been established:

```php
$app->middleware()->routed(
    AdminAuth::class,
    when: static fn(HttpContext $ctx): bool => $ctx->route->module === 'Admin',
);
```

An outgoing condition receives the **current response** instead of a request, so it
can decide on the response produced so far — including the one produced by an earlier
outgoing middleware:

```php
$app->middleware()->outgoing(
    WebpResponse::class,
    when: static fn(ResponseInterface $response): bool => $response->getStatusCode() === 200,
);
```

Returning `false` skips the middleware for that request. Request conditions are
evaluated on every request, so they can also depend on external state.

### One way to write one

Middlewares are plain PSR-15: `process($request, $handler)`. Before / delegation /
after composes naturally around `$handler->handle()` — no parallel protocol.

```php
final class Timing implements MiddlewareInterface
{
    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        $start = hrtime(true);
        try {
            return $handler->handle($request);
        } finally {
            $this->record(hrtime(true) - $start);
        }
    }
}
```

- Returning a **response** without calling `$handler->handle()` short-circuits: the
  inner layers never run. Outer middlewares still wrap it. This is what an auth or a
  cache middleware needs.
- Local variables survive across both phases, so there is no per-request state to
  store anywhere else.

`finally` is for metrics and cleanup, which run on every outcome. A transaction has a
different semantic — commit on success, rollback on failure:

```php
final class Transaction implements MiddlewareInterface
{
    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        $this->db->begin();
        try {
            $response = $handler->handle($request);
            $this->db->commit();
            return $response;
        } catch (Throwable $e) {
            $this->db->rollback();
            throw $e;
        }
    }
}
```

An exception nobody catches simply keeps going up, and the kernel turns it into a
response.

### What an after phase is not

An error response built by the kernel has **not** gone back through the code after
`$handler->handle()`. This is deliberate: when the stack fails halfway, some
middlewares were entered and some were not, so replaying their after-phase would give
a result nobody can predict. Four distinct things are easy to confuse:

| | Runs on |
| --- | --- |
| code after `$handler->handle()` | a response the inner layers actually returned |
| `finally` | every outcome, including an exception — for cleanup |
| `outgoing` | the response produced by the whole cycle, whatever its origin |
| `outgoing(..., always: true)` | every response that really leaves the application |

The **outgoing middleware band** is the response phase with a real contract: the phase
is attempted once for each response produced by the request cycle — from the happy
path, a short-circuited request or an exception. It executes a `Response -> Response`
transformation. If an outgoing middleware throws, the phase stops: the exception is
converted to a new error response and the transformations applied earlier in the band
are discarded. Headers that must survive an outgoing failure belong in an
`always` outgoing middleware.

```php
$app->middleware()->outgoing(WebpResponse::class);

// WebpResponse implements Kaly\Core\Middleware\OutgoingInterface:
final class WebpResponse implements OutgoingInterface
{
    public function process(ResponseInterface $response, HttpContext $ctx): ResponseInterface
    {
        return $response->withHeader('X-Format', 'webp');
    }
}
```

An outgoing middleware also runs on responses with no route at all (an incoming
short-circuit, a routing 404) - guard `route` and `locale` with `hasRoute()` and
`hasLocale()`:

```php
final class RouteHeader implements OutgoingInterface
{
    public function process(ResponseInterface $response, HttpContext $ctx): ResponseInterface
    {
        return $ctx->hasRoute()
            ? $response->withHeader('X-Route', $ctx->route->controller)
            : $response;
    }
}
```

An outgoing middleware marked `always` is a **guarantee** rather than a step. It runs
on every response that leaves the application, including the error response that
replaces a failed outgoing phase or a failed final commit. Because of the latter it
can run more than once for one request, so it must stay free of side effects. It can
be a plain closure:

```php
$app->middleware()->outgoing(
    static fn(ResponseInterface $response, HttpContext $ctx): ResponseInterface
        => $response->withHeader('X-Request-Id', $ctx->request->getHeaderLine('X-Request-Id')),
    always: true,
);
```

The two do not overlap:

- a regular **outgoing** middleware is part of producing the correct result. If it
  fails, the request fails — the exception becomes an error response;
- an **always** outgoing middleware is an enhancement. If it fails, the response it
  received goes on unchanged and the error is reported (never-mask). A closure that
  does not return a response is treated the same way.

`onTerminate()` is not that hook either: it runs once the context is complete, and it
is a notification whose errors must not change the response.

## Env variables

`App` loads `.env.local` and then `.env` from the base directory. Both are optional.
The priority is **process environment > `.env.local` > `.env`**: loading a file only
fills missing values, including when an existing value is empty.

| File | Git | Purpose |
| --- | --- | --- |
| `.env` | Tracked | Safe defaults without secrets (`APP_DEBUG=false`) |
| `.env.local` | Ignored | Local overrides and secrets (`APP_DEBUG=true` for development) |

Add `.env.local` to your application's `.gitignore`. Separate `.env.example` and
`.env.dist` files are unnecessary: the versioned `.env` is the reference. Before
tracking an existing `.env`, remove any secrets it contains.

In production, prefer environment variables injected by the server, Docker, Compose
or a secrets manager; neither file is required. Set `IGNORE_DOT_ENV=1` or pass
`loadEnv: false` to `App` to skip both files. Define the flag before constructing
the app.

For tests, define configuration explicitly and disable all env files in `phpunit.xml`
before any app is constructed (as in Kaly's own PHPUnit configuration):

```xml
<php>
    <env name="IGNORE_DOT_ENV" value="1"/>
</php>
```

There is no automatic environment-specific selection: `APP_ENV` does not control
loading, and `.env.dev`, `.env.test` and compiled dotenv files are not loaded.

`Env` reads `$_ENV` with a read-only `getenv()` fallback, so real environment variables
are visible even when `variables_order` does not contain `E`. `$_SERVER` is deliberately
not consulted. Kaly never calls `putenv()`: values written by `Env::set()` or `Env::load()`
live in `$_ENV` (the `Env` view), while `getenv()` called directly still sees the original
process value.

`Env::load()` skips keys that are already defined unless `$overwrite` is `true` (which then only replaces what
Kaly sees via `Env`). An explicit `null` in `$_ENV` counts as defined.

The loader is strict: keys must be valid ASCII environment variable names
(`^[A-Za-z_][A-Za-z0-9_]*$`) and each parsed value is a string. Kaly uses its own
small dotenv scanner rather than PHP's INI parser: the grammar is deterministic,
values are never interpolated or evaluated, and INI sections or array syntax are
rejected. Use the typed `Env::getBool()` / `getInt()` / `getFloat()` / `getArray()`
accessors to interpret values. The whole file is validated before any value is
written, so an invalid file loads nothing.

`Env::parse()` applies the same rules and returns the values without touching the
environment. `Env::parseString()` is the pure string-level operation behind it. A
test can use either method to keep a reference file valid:

```php
public function testVersionedEnvIsValid(): void
{
    $env = Env::parse(dirname(__DIR__) . '/.env');
    $this->assertArrayHasKey('MAILER_DSN', $env);
}
```

The file naming convention follows Symfony, but the syntax is intentionally smaller
than Symfony Dotenv: a `.env` file is a textual representation of server environment
variables, not a shell-like configuration language. There is no variable
interpolation, command evaluation or type conversion:

- Blank lines and full-line `#` comments are ignored. Full-line `;` comments remain
  accepted for legacy files, but a semicolon never truncates a value inline:
  `PASSWORD=abc;def` is read literally.
- Outside quotes, a `#` starts an inline comment only when preceded by a space or
  tab: `VALUE=abc # note` yields `abc`, while `VALUE=abc#note` stays intact.
- Unquoted values trim outer horizontal whitespace and preserve inner spaces.
- Single and double quotes are stripped. Quoted values may span multiple lines;
  inside single quotes everything is literal, and inside double quotes only `\"`
  and `\\` are interpreted. Other escape sequences, including `\n`, stay literal.
- Line endings are normalized to LF before parsing, including inside multiline
  quoted values, so the same file produces the same values on Linux and Windows.
- Shell syntax is not supported: `export KEY=value` is rejected, while a variable
  actually named `export` can still be assigned with `export=value`.
- Duplicate keys, malformed assignments, invalid names, INI sections, NUL bytes,
  unterminated quotes and text after a quoted value are rejected with the physical
  line number.
- Empty vs absent: `Env::get()` returns its default (`null`) for an empty value, so an
  empty entry and a missing one are indistinguishable through it. Use
  `Env::getString()` (returns `''`) or `Env::has()` to tell them apart.

Kaly and Docker Compose can share a compatible subset: `KEY=value` entries, blank
lines, full-line `#` comments and simple quoted values. Their parsers are not
identical, especially around escaping and expansion, so avoid relying on those
edges in a shared file.

`APP_DEBUG` toggles debug mode (error reporting, debug logger, directory setup).

`APP_TIMEZONE` sets the global PHP timezone in `App::__construct()`, before boot.
When it is absent, Kaly leaves the
global timezone alone (`php.ini` or a prior `date_default_timezone_set()` survives) — no
`UTC` is imposed. The injected `SystemClock` follows the PHP default timezone, so it
sees `APP_TIMEZONE`; pass an explicit `'UTC'` (`new SystemClock('UTC')`) when the
business clock must stay UTC.

## Modules

All folders in the modules dir with a `config.php` are modules. Config files return a
closure run during bootstrap, which configures the module and provides definitions for
the DI container. Each `config.php` is the local composition root for its module's
services and can declare routes. Kaly runs an optional `routes.php` after each
config. Modules run in sorted folder order and their definitions are then merged
by priority (lower first). An explicit priority
set by the module controls that merge order. Every module is routable by convention
under its name.

Registration is eager, resolution is lazy, request behaviour is route aware. See
[Modules](modules.md).

## The DI container

All definitions provided by the module configs are merged, then the framework
registrations and defaults (PSR-17 factories, router, logger...) are applied for
whatever is still missing, then the `configure()` hooks run as the last explicit
pass before the container snapshots them.

Keep component composition in its owning module. Use `configure()` for application
integration and deliberate replacements, such as a different implementation in a
test or runtime. Both contribute to the same object graph; there is no separate
configuration subsystem. See [Modules](modules.md#configphp) for ownership and
[DI](di.md#constructor-values) for supplying environment values and scalars.

The primitives are explicit: `instance()`, `factory()`, `bind()` and `alias()`
declare something new, while `rebind()` intentionally replaces an existing
definition — a module service or a framework default alike, since everything
exists by the time `configure()` runs. Aliases are not replaceable definitions:
remove the id before re-registering it. Registering an existing id throws a
`DefinitionException`, and so does `rebind()` on an unknown one or on an alias:

```php
// a module config.php, or the framework defaults, already defined this id
$app->configure(static function (Definitions $di) use ($logger): void {
    $di->remove(App::DEBUG_LOGGER);
    $di->instance(App::DEBUG_LOGGER, $logger);
});
```

Use [`eagerAssertions(false)`](di.md#registration-assertions) before boot to
skip optional DI checks for this application, including all its modules.

The container is instantiated ONCE during boot. Subsequent requests on the same app
instance reuse it.

## Routing

Every url belongs to one module, which resolves it with its route table, its
custom resolvers and the convention. See [Routing](routing.md).

A controller must return one of:

- a `ResponseInterface` (used as-is)
- a `Kaly\View\View` (rendered to HTML by the configured renderer)
- a `Kaly\Http\JsonResult` (JSON response with status and headers)
- an `array` (JSON response)
- a `string` (HTML response)

Returning `null` (eg: a forgotten `return`) is a programming error and throws.
To answer with no body, return an explicit empty response instead, eg: a 204
from the PSR-17 response factory.

