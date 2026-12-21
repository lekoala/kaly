---
layout: default
title: Versioning
nav_order: 29
---
# Versioning

Kaly follows [SemVer](https://semver.org). Before 1.0, a minor release (`0.7`,
`0.8`) may break; after 1.0, only a major does. This page states what the
promise covers, so that "breaking" has a precise meaning before and after 1.0.

A 1.0 promises what it will no longer break, not what it adds: the 1.0 tag
contains no new feature, only the last 0.x minus its pre-1.0 warnings.

## Tiers

Every public symbol belongs to one of three tiers:

| Tier | Meaning | How to recognize it |
|---|---|---|
| **API** | Stability promised | Everything public that is not in the two tiers below |
| **Accessible internal** | Public only because the plumbing needs it; may change in any release | `@internal` on the class or method |
| **Experimental** | Shipped, named explicitly, not yet promised | Listed in [Experimental](#experimental) below, never implied |

Experimental is never a catch-all: a symbol is experimental only when this page
names it. Using an `@internal` symbol from an application is a friction to
report: either Kaly exposes a supported API for the need, or the usage goes away.
`@internal` does not forbid Kaly's own test suite: it may inspect internals
(`RouteCollection::toArray()`) to verify a contract.

### Experimental

- `Kaly\Core\Preload`: the recording and the generated script may change shape.
- `Kaly\Core\Feedback\{MessageType,Message,Flash}`: the user-feedback
  representation and storage format are being proven with consumers.

## Deriving the public surface

The public surface is derived, not maintained by hand. In order of priority:

1. what `docs/` explicitly presents to applications;
2. what an application must *implement* (interfaces, extension points);
3. what the [witness application](https://github.com/lekoala/kaly-demo-app) uses **among the promised APIs**.

The witness application confirms, it does not promote: if it touches an
`@internal` or experimental symbol, that is a friction to resolve, not a reason
to promise the symbol. A witness may be an existing application; it does not have
to be a project built for Kaly. The 1.0 surface is extracted from these three
sources, then reviewed. The snapshot records the current state; see the
[public API boundary note](design/public-api-boundaries.md) for the review
principles and [architecture enforcement](architecture-enforcement.md) for the
contracts now checked mechanically.

## Public API snapshot

The shape of the promised surface is committed in
`tests/Contract/fixtures/public-api.json`. `php tools/public-api.php --dump` regenerates it
from `src/`; `php tools/public-api.php` compares the source with the committed file
without writing it, and CI runs the check. The snapshot records stable symbols
only: `@internal` classes and members and the experimental symbols listed above
are excluded. It captures class kind and modifiers, inheritance and interfaces,
public members (and protected members of classes that can be extended), constant
values, enum cases, parameter names and order, types and nullability, default
values, and by-reference or variadic parameters. It also captures contractual
PHPDoc contracts: `@template`, generic `@param`/`@return`/`@var`, callback
signatures (`Closure(...)`/`callable(...)`), `@extends`, `@implements` and
public `@phpstan-type` aliases, normalized without their descriptions. It does
not capture method bodies or private members. The opt-in global functions of
`Debug/functions.php` (`d()`/`dd()`) are not reflected: loading that file would
collide with Symfony VarDumper, and a dedicated test guards their signatures
instead.

It also records public properties and hook details. Public properties are recorded
with their effective access shape (read visibility, asymmetric set visibility,
readonly and read-only virtual properties); where the property is stored, virtual
or hooked is recorded separately under `propertyImplementation`. That implementation
detail is visible for review because it can affect references, reflection or
serialization, but changing it is not automatically a public contract break when
the property signature stays compatible.

The generator fails when a stable signature references an `@internal` or
experimental symbol: that is a leak to resolve, not a reason to promise the
internal symbol.

A snapshot diff is a contract review, not a rejection. Adding a class is minor;
removing a symbol, renaming a public parameter or adding a required method to an
implementable interface is major. The snapshot protects the shape, not the
behavior: the [behavioral stability](#behavioral-stability) below remains covered
by tests.


## Interfaces implemented by applications

Adding a required method to a public interface breaks every implementation.
When a capability evolves, it goes through a separate, optional interface
(`ScheduledTaskDispatcher` next to `TaskDispatcher` is the model), or waits for
a major. This is the easiest break to cause by accident: review every change to
an interface listed in the inventory with this rule in mind.

## Supported versions

| Dependency | Promised |
|---|---|
| PHP | `^8.4` |
| PSR-7 messages | `psr/http-message` 2 |
| PSR-3 logger | `psr/log` 1, 2 and 3 |
| Twig, through `TwigRenderer` | 3 |
| Latte, through `LatteRenderer` | 3.1 |
| Symfony Translation, through `SymfonyTranslator` | 7 |
| `lekoala/kaly-contracts` (task and view interfaces) | 1 (view since 1.1) |

PHP 8.4 is the minimum supported runtime. The reference runtime is the latest
stable PHP release (PHP 8.6 at the time of writing), used for primary CI,
tooling and benchmarks.

Adding support for a new major of a dependency is a **minor** change, as long as
the majors already promised stay supported. Raising the PHP minimum or dropping
a promised major is a **major** change.

## Behavioral stability

The promise covers documented behavior, not only signatures:

- conventional url shapes (dashed actions, invokable controllers, mounts, locale
  prefixes);
- `404` and `405` responses, and that a `405` is authoritative: a path known
  for other methods is never reinterpreted by a later resolver;
- canonical redirects: `307` by default, so the HTTP method is preserved;
- route precedence: a module's resolvers run by priority (lowest first), then
  declaration order — the route table at 0 (the position of its first
  `routes()` call), custom resolvers at 0 unless given another priority, the
  convention at 1000 — and claims are separate islands;
- the error page, locale resolution and session cookies.

A helper declared internal may still shape public behavior: `Str::camelize()`
builds conventional urls, so the urls it produces are frozen even if the
algorithm is not promised as a function.

## Breaking changes

A breaking change needs, in the same change:

- a demonstrated reason — an architectural or semantic problem, not naming,
  symmetry or internal organization;
- an entry in `UPGRADE.md`;
- the migration of the witness application.

## Deprecation

From 1.x, a deprecated API (`@deprecated` plus a migration note) stays
supported until a major allows its removal. Before 1.x there is no notification
mechanism: breaks go through `UPGRADE.md`.

## Lazy compilation

A route table compiles at its first use, and the compilation validates every
declaration of the table: middleware, action signatures, duplicate names,
colliding routes, missing actions. A request reaching a table therefore
validates the whole table. A table that is never reached — an unvisited claim, a
table preceded by a resolver that answers first, a module no test visits — stays
unvalidated. This is a choice, not a guarantee: test each table at least once.

`Router::compile()` is this verification entry point: it lives on the concrete
`Router`, never on `RouterInterface`, and the default container registers
`Router::class` as an alias of the same instance so diagnostics can reach it.
`Router::describe()` is the public inspection surface of the routing
declaration; `RouterInspector` stays `@internal` plumbing that formats it.

## Detection

When an application declaration is wrong, Kaly reports it at the earliest step
that already has the information — boot, table compilation, or first
resolution — and the message names what is needed to fix it (service,
parameter, route, provenance, cause). `tests/DiagnosticsTest.php` locks the level
of detection and the information carried by each message, not its wording.
Kaly is not a static analyzer: a mistake that is only visible when the code runs
is detected when it runs.

| Mistake | Detected at |
|---|---|
| Missing middleware on a route | Table compilation |
| Action signature the url cannot satisfy | Table compilation |
| Duplicate route name | Table compilation |
| Routes colliding on equivalent canonical patterns | Table compilation |
| Route targeting a missing controller or action | Table compilation |
| `localized()` without locale prefixes, or with undeclared locales | Boot (module registration) |
| Per-locale paths in a non localized module, prefixes enabled | Table compilation |
| Unresolvable constructor dependency | First resolution |
| Binding to a missing class | Boot with `zend.assertions=1` (development), first resolution otherwise |
| Service defined by two modules (`merge()` conflict) | Boot, naming both modules |

Known limits, kept on purpose:

- route collisions compare canonical patterns, they do not prove regex
  equivalence: `\d+` and `[0-9]+` are not reported as colliding;
- per-locale paths without prefixes in a non localized module are not an error:
  distinct full paths (`/medecins/`, `/artsen/`) match and generate symmetrically.

## Naming

Names are not changed for uniformity. `TaskDispatcher`, `Translatable`,
`TrustedProxy` and `RouteLocale` keep their names; suffixes (`Interface`,
`Middleware`, `Exception`) are kept where they distinguish a role. This decision
is recorded so that it is not reopened.

## Inventory v0

A first pass, extracted from `docs/` and `src/` before the final classification.
It lists entry points and the interfaces applications implement, to spot early any
`@internal` symbol used as an extension point. The [snapshot](#public-api-snapshot)
records the shape of the current surface; assigning each symbol its final tier is
the next review step, not something the snapshot decides.

### Entry points

| Area | Symbols |
|---|---|
| Composition | `Core\App`, `Core\ModuleConfig`, `Core\Paths`, `Di\Definitions` (kaly-di), `Util\Env` |
| Routing | `Router\Routes`, `Router\RouterInterface`, `Router\RoutePath`, `Router\TrailingSlash`, `Router\RestActionNaming`, `Http\Exception\RedirectException` |
| Request cycle | `Core\HttpContext`, `Core\AbstractController`, `Core\ViewResponder`, `Http\JsonResult`, `Http\FileResponseFactory`, `Http\ConditionalRequest`, `Http\RequestUtils` |
| Input and validation | `Http\Input\RequestInput`, `Http\Input\InputMapperInterface`, `Validation\Validator`, `Validation\ValidationResult`, `Validation\Violation`, `Core\ViolationMessageResolver` |
| Errors | `Ex`, `Http\Exception\HttpException` and its subclasses, `Http\ExceptionHandlerInterface`, `Core\LocalizedExceptionHandler` |
| Middleware | `Http\Middleware\*` (`TrustedProxy`, `FileServer`, `PreventSensitivePathAccess`, …), `Core\Middleware\RouteLocale`, `Core\Middleware\RequestIdHeader`, `Asset\Middleware\AssetServer`, `Auth\Middleware\BasicAccessMiddleware` |
| Security | `Http\Csrf\Csrf`, `Http\Csp\Csp`, `Crypto\Hmac`, `Crypto\Secret`, `Auth\PasswordHasher`, `Auth\SessionAuthentication`, `Auth\PermissionSet` |
| Views and i18n | `View\View`, `View\Adapter\{Twig,Latte,KalyTpl}Renderer`, `I18n\Translator`, `I18n\Locale` |
| Tasks | `Task\DirectTaskDispatcher`, `Test\RecordingTaskDispatcher` |
| Foundations | `Clock\SystemClock`, `Clock\FrozenClock`, `Log\FileLogger`, `Util\{Args,ArgsInputException,Arr,Assert,Cast,Dates,Fs,Json,Lists,Str,Types}` |
| Civil values | `Time\{CivilDate,CivilTimeOfDay,CivilDateTime}` |
| Observability | `Debug\OpcacheStatus`, `Debug\Profile`, `Debug\ServerTiming` |
| Tests | `Test\TestClient`, `Test\TestResponse`, `Test\MemorySessionProvider` |
| Experimental | `Core\Preload`, `Core\Feedback\{MessageType,Message,Flash}` |

All symbols are under `Kaly\`.

### Interfaces applications implement

| Interface | Extension point |
|---|---|
| `Router\ResolverInterface` | Dynamic routing (CMS pages, legacy urls) |
| `Http\Input\RequestInput`, `Http\Input\ValidatableInput` | Typed request input |
| `Validation\HasValidationResult` | Exceptions carrying a validation outcome |
| `Http\ExceptionHandlerInterface`, `Http\ErrorPageInterface`, `Http\DebugPageInterface`, `Core\ErrorViewInterface` | Error handling and rendering |
| `Http\Session\SessionProviderInterface`, `Http\Session\SessionInterface` | Session storage for concurrent runtimes |
| `Core\Middleware\OutgoingInterface` | Outgoing middleware |
| `View\RendererInterface` | Template engines, provided by `lekoala/kaly-contracts` |
| `I18n\TranslatorInterface`, `I18n\Translatable` | Translation backends, translatable values |
| `Asset\AssetsInterface` | Asset url strategy |
| `Task\TaskDispatcher`, `Task\ScheduledTaskDispatcher` | Background tasks, provided by `lekoala/kaly-contracts` |

PSR-15 `MiddlewareInterface` and PSR-11 containers are standards, not Kaly
contracts.

The task and view interfaces live in `lekoala/kaly-contracts`, a PHP-only
package (the task interfaces frozen at 1.0, the view interfaces at 1.1), so that
engines such as `kaly-tasks` or template adapters implement them without
depending on Kaly. They keep the `Kaly\Task` and `Kaly\View` namespaces.

### Findings

- No `@internal` symbol is documented as an extension point. `Hooks` and
  `RoutingHandler` are named in the guides to explain the cycle, and are reached
  through `App::onBoot()`/`onError()`/`onTerminate()` and the fixed routing step.
- `RouteCollection::toArray()` is `@internal`: the test suite uses it to verify
  route contracts; applications list routes through `urlFor()` instead.
- `TableResolver` and `ConventionResolver` are `@internal`: the router builds
  them from the module declaration. An application declares tables through
  `ModuleConfig::routes()` and `claim()`, and tests them through requests.
- `RoutePath` is promised: a custom resolver decodes its raw segments with
  `decode()`, and an application url generator encodes with `encode()`.
