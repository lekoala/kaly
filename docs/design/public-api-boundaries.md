---
layout: default
title: Public API boundary note
nav_exclude: true
---
# Public API boundary note

This note records the durable conclusions of the pre-1.0 public API review.
It is not an inventory: `tests/Contract/fixtures/public-api.json` is the
current machine-checked state, and this document explains the boundaries and
open questions behind it.

## Principle

The promised surface follows responsibility, not PHP visibility. A type or
method can be `public` because PHP plumbing needs it while remaining outside
the stability promise through `@internal`. Marking a symbol internal changes
the promise, not runtime behavior; framework tests may still inspect it.

Application-facing API is derived from, in order:

1. what the documentation teaches applications to use;
2. what applications must implement or extend;
3. what the witness application uses among the promised APIs.

A witness application confirms a boundary; it does not promote an internal
symbol merely by touching it. Such usage is friction to remove or a reason to
design a supported contract deliberately.

## Boundaries already applied

### Application lifecycle

`App` keeps application lifecycle and configuration operations public:
creation, configuration, middleware registration, hooks, boot, request
handling, shutdown, paths and container access. Loaded modules and the kernel
are framework state rather than application configuration, so `App::modules()`
and `App::kernel()` are internal. Composer metadata reading was an internal
implementation detail and is private.

### Module phases

`ModuleConfig` is the application-facing configuration contract. It exposes
the declaration DSL and configuration paths used by `config.php` and
`routes.php`. The concrete `Module` is internal: it is the mutable declaration
while loading and the frozen read model consumed by the framework afterwards.

This is a typed phase separation, not a copied model. `Module::freeze()` already
enforces the phase transition at runtime; two objects would duplicate state and
accessors without changing the application responsibility. The fluent DSL,
typed arguments and chaining intentionally remain unchanged.

### Routing

Applications consume routing through `RouterInterface` and implement dynamic
routing through `ResolverInterface`. `RouteRequest` is part of that extension
contract because resolvers receive it. `Route`, `Routes` and the declaration
members of `RouteDefinition` describe routes and remain public where the DSL
requires them.

The router's construction and its frozen module topology are framework plumbing:
`Router::__construct()`, `RouteScope`, `ActionSignature` and `RedirectUris` are
internal. A custom route-scope implementation would be an accidental extension
point today; if a real need appears, it must be documented and promoted
explicitly.

### Middleware registration

Applications register middleware through the typed `Registry` facades:
`incoming()`, `routed()` and `outgoing()`. `clear()` and `has()` remain public
configuration/introspection operations. The shared `add()` implementation is
private, while `band()`, `lock()` and `toArray()` are internal runner plumbing.
`lock()` is additionally restricted to `App` because boot owns the freeze point.
`OutgoingRunner` is internal pipeline machinery.

### Internal framework plumbing

The pipeline assembly, render composition and PSR-17 discovery are internal:
`RequestDispatcher`, `RenderEnvironment`, `Runner`, `Psr17Discovery`,
`LatteNamespacedLoader` and `Twig\KalyExtension`. Guides may name them to
explain the cycle or rendering, but applications use `App`, `Registry`,
`ViewResponder` and the renderer contracts.

### HTTP context and cycle

Three options were compared for `HttpContext`:

| Option | Outcome |
|---|---|
| Application interface | Rejected: low initial cost, but either forces every consumer onto a new type or leaves direct `HttpContext` injection unchanged |
| Extraction of internal cycle piloting | Retained: `HttpContext` remains the injected application type while internal `HttpCycle` pilots the same object |
| Keeping one public type | Rejected: simpler architecturally, but lifecycle mutation continues to pollute completion and obscure responsibility |

The retained design uses an internal subtype rather than a copied state object
or a facade. There is one source of truth, no systematic delegation and no
additional object per request. The cost is that `HttpContext` is no longer
`final`; the protected state needed by `HttpCycle` is internal framework
plumbing, not an extension contract. The direct hierarchy is therefore declared
`#[Sealed(HttpCycle::class)]`: native `@inheritors` would reject unauthorized
concrete consumers, but this boundary is stricter because unauthorized
intermediate branches are not part of the design either. `useLocale()` and
`useSession()` remain application operations.

The PHP 8.4 experiment exposes the context state through native properties:
stored state, strict `get` hooks for invariants, lazy `get` hooks for per-cycle
resources, and explicit methods for operations (`session()`, `url()`, `urlFor()`,
availability probes and mutations). See [Http context](http-context.md) and the
[property-oriented APIs note](property-oriented-apis.md).

### Paths and filesystem effects

`Paths` builds paths; `Fs` performs filesystem effects. `Paths::base()` is the
single base-path contract, and creating a directory is explicit through
`Fs::ensureDir()` rather than hidden in a path helper.

## Unreleased PHP baseline and context experiment

Kaly now has a PHP 8.4 minimum compatibility floor and treats PHP 8.6 as its
reference runtime. The `HttpContext` migration to native properties and hooks
is the first application of the convention; other packages and automated style
rules are intentionally out of scope until the experiment is reviewed.

## Confirmed application contracts

The review confirmed these as public despite limited documentation at the
time:

- `RouteRequest`, because it is the input of `ResolverInterface::resolve()`;
- `ServerRequestFromGlobals`, because a custom SAPI entry point may need it;
- `ArraySession`, because applications and test providers can use it directly.

`ResponseEmitterInterface` is also the SAPI integration contract and should
remain public even when most applications use the default runner.
`RouteGenerationException` crosses into application code when generation fails
and therefore cannot be treated as private machinery.

## Snapshot rules worth keeping

The public API snapshot is the review mechanism, not a handwritten list:

- stable signatures must not reference internal or experimental types;
- contractual PHPDoc generics are part of the snapshot because static inference
  is part of the API;
- opt-in global debug functions stay outside reflection because loading them
  can collide with Symfony VarDumper, so a dedicated test guards their shape;
- experimental symbols are allowed only when `docs/versioning.md` names them.

Kaly DI needs the same kind of explicit boundary review in its own repository:
its container, definitions, injector, reflection and error contracts are not
covered by the `Kaly\` snapshot. The 0.7 registration cleanup narrowed the
surface, but it did not remove the need for that review.

## Open pre-1.0 boundary questions

These review candidates remain unresolved. They are not instructions to change
the API by themselves; each decision needs a demonstrated application need or a
witness migration.

| Symbol or group | Question |
|---|---|
| `SetCookieHeader` | Is the stateless cookie-header builder a supported public primitive or only `Cookies`/`SessionCookie` plumbing? |
| `RouteDefinition::paths()` and `pathFor()` | Are these resolver introspection methods rather than declaration DSL? |
| `AssetView`, `AuthView`, `CsrfView`, `UrlView` | Are they the contract offered to custom renderers, or implementation objects behind `$shared`? |
| `NullAssets` | Is the null strategy a supported bindable implementation or only a framework default detail? |
| `AcceptLanguage` | Is negotiation parsing a reusable public helper or part of `RequestUtils`? |
| `HttpPath`, `PublicFilePolicy`, `SensitivePathPolicy` | Are these reusable security policies for custom middleware, or details of the bundled guards? |
| `CookieSessionInterface`, `SessionCookie` | Which parts are storage implementation contracts and which are transport details? |
| `DebugPage` | Is the debug-page implementation a supported replacement point beyond `DebugPageInterface`? |

`ViewErrorPage` is already `@internal` and absent from the snapshot.

Keeping these questions explicit is preferable to treating accidental PHP
visibility as a promise. When one is answered, the snapshot, documentation and
upgrade notes must change together.
