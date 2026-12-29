# Changelog

## 0.22.0 - 2026-12-29

- **Breaking:** require PHP `^8.4` and expose public state through native
  properties across the library. `HttpContext` exposes stored `request`,
  `profile`, `middlewares` and `callbackErrors`, strict `route`, `locale` and
  `response` hooks, lazy `auth`, `cookies`, `csp` and `requestId` hooks, and
  derived `clientIp`; `session()`, `url()`, `urlFor()`, `has*()` and `use*()`
  remain methods. `App` exposes `middleware` and `paths`; public value objects
  and services expose `InputResult` fields, `ValidationResult::$violations`,
  `Authentication::$principal`/`permissions`, `Csp::$nonce`, `Profile::$metrics`,
  `Authorization` fields, `AuthView::$principal`, `CsrfView::$fieldName`/
  `headerName`, `Router::$locales`/`mounts`/`defaultModule`, translator and
  `LocaleResolver` configuration, `TestResponse::$response`,
  `TestClient::$cookies`, `Routes::$definitions`, `Args::$positionals`,
  `Preload::$files` and `RecordingTaskDispatcher::$tasks`. Boolean questions
  remain `is*()`/`has*()` methods and no property shares a method name, except
  `RouteDefinition`'s fluent declaration setters (`name()`, `defaults()`,
  `priority()`) that configure its public declaration fields. There are no
  aliases. See the [upgrade guide](UPGRADE.md) and the
  [property-oriented APIs note](docs/design/property-oriented-apis.md).
  CI and development tooling now use PHP 8.6 as the reference runtime while
  keeping PHP 8.4 as the compatibility floor; the public API snapshot records
  property hooks separately from the public property contract.
- **Breaking:** align named arguments with interface contracts and clearer
  placeholders: `Cookies` uses `$key`/`$value`, `ArraySession::setId()` and
  `NativePhpSession::setId()` use `$id`, `Dates::compareDate()` uses
  `$left`/`$right`, and `ErrorHandler::generateError()` uses `$exception`; see
  the [upgrade guide](UPGRADE.md).
- **Breaking:** `RedirectException::$url` and
  `MethodNotAllowedException::$allowedMethods` are public readonly properties,
  replacing `getUrl()` and `getAllowedMethods()`. `RedirectException` accepts
  `string|UriInterface`, and the leaf framework HTTP exceptions are final; see
  the [upgrade guide](UPGRADE.md).
- **Breaking:** seal `Kaly\Ex` to its direct framework subclasses
  (`HttpException`, `RouteGenerationException`, `ArgsInputException`), make
  `RouteGenerationException` final, and make `AbstractController::$request`
  readonly. `NotFoundException` and `ForbiddenException` remain open semantic
  bases for application 404/403 exceptions; see the [upgrade guide](UPGRADE.md).
- Mark framework pipeline plumbing as `@internal`: `RequestDispatcher`,
  `RenderEnvironment`, `Runner`, `Psr17Discovery`, `LatteNamespacedLoader` and
  `Twig\KalyExtension` leave the stable public API surface without runtime
  behavior changes. The default `DebugPage` implementation, the `NullAssets`
  fallback, the `RouteDefinition::paths()`/`pathFor()` introspection helpers and
  `App::getLocales()` are also `@internal`; applications replace the defaults
  through their interfaces and read route declarations from the public route
  fields.
- Add `Router::describe()` for a serializable inspection snapshot of module
  mounts, namespaces, module middlewares, effective resolver order, explicit
  route tables and claims — each localized claim filtered to the routes actually
  accessible under its prefix — without resolving or executing custom resolvers.
  Add `Router::compile()` for explicit, idempotent route-table compilation in
  diagnostics and CI. Compilation remains lazy during normal request handling.
  With the framework default router, the container also exposes `Router::class`
  as an alias of the same instance; an
  application-owned `Router::class` service or configuration always wins. See the
  [routing inspection recipe](docs/recipes/routing-inspection.md).
- Record callback signatures and public PHPDoc type aliases in the public API
  snapshot. `Router` now owns the `RouterDescriptionData` and nested aliases
  used by `Router::describe()`, and `Routes::group()`/`ErrorHandler::handle()`
  document their callback signatures.
- Document `--classmap-authoritative` as a measured production Composer
  setting, including its boot and first-request savings and the need to declare
  module namespaces in the root autoload configuration.
- Fix `AssetSources` on Windows: registering the same directory twice with
  different separators (`/` and `\`) is now idempotent instead of being
  rejected as a different directory.

## 0.21.0 - 2026-12-17

- Reduce HTTP request work for unquoted header fields, language negotiation
  and conventional actions in modules without explicit routes. Conventional
  URL generation now strips REST verb suffixes once.
- Require `lekoala/kaly-di` `^0.8` and add `App::eagerAssertions(false)` to
  skip optional DI registration checks across modules and application hooks.
  Checks remain enabled by default when PHP assertions are active.
- Test against optional kaly-tpl 0.8 and document its changes to relative
  template names and managed docblocks in the [upgrade guide](UPGRADE.md).
- Declare targeted architectural contracts with kaly-mago 0.4: `HttpContext`
  is sealed to its internal `HttpCycle` specialization, kernel/boot lifecycle
  mutations are restricted to their owning collaborators, and `Kaly\Test` is
  marked as test-only tooling. Kaly's development analysis moves to Mago
  `^1.66.3`; the new [architecture enforcement page](docs/architecture-enforcement.md)
  documents the mechanism, mutation proofs and the continued role of Guard,
  kaly-tests and the public API snapshot.

## 0.20.0 - 2026-12-13

- **Breaking:** `lekoala/kaly-di` is updated to `^0.7`: registrations are
  explicit (`instance()`, `factory()`, `bind()` and `alias()`), framework
  defaults use `Definitions::defaults()`, definition locking is replaced by
  container snapshots, module composition follows strict atomic merging, and
  ambiguous object unions/intersections in action signatures no longer select
  a `RequestInput` branch arbitrarily. See [the migration guide](UPGRADE.md).
- Add the first-feature guide: it progresses from the scaffold to a typed JSON
  action, validated input, constructor-injected context, an executable
  `kaly-tests` HTTP test and an optional kaly-tpl HTML action. The README,
  documentation home, scaffolding documentation and generated controllers now
  point to that progression.
- **Breaking:** HTTP cycle piloting is extracted from the application-facing
  `Kaly\Core\HttpContext` into the internal `HttpCycle` subtype. `bind()`,
  route/router seeding, final response completion, session commit/close and
  diagnostic recording no longer belong to the context type seen by
  applications, while direct injection, `from()`/`tryFrom()`, `useLocale()`
  and `useSession()` are preserved. `HttpContext` is no longer `final` to
  permit that internal specialization; see [the migration guide](UPGRADE.md).
- **Breaking:** routing and middleware internals no longer count as stable
  application API: `App::composerInfo()` is private; `RouteScope`,
  `ActionSignature`, `RedirectUris` and `Router::__construct()` are internal;
  `Registry::add()` is private in favor of the typed `incoming()`, `routed()`
  and `outgoing()` facades, with `band()`, `lock()` and `toArray()` internal;
  the outgoing runner is internal pipeline machinery. Runtime behavior is
  unchanged; see [the migration guide](UPGRADE.md).
- **Breaking:** module configuration and routing files now use the dedicated
  `Kaly\Core\ModuleConfig` contract: it exposes only the declaration DSL and
  configuration paths, while the concrete `Module` becomes the framework's
  internal mutable declaration and frozen read model. `App::modules()` is
  internal with it. Runtime behavior is unchanged; see [the migration
  guide](UPGRADE.md).
- **Breaking:** `Paths::$base` is private and `base()` is the single base-path
  contract, removing the duplicate property/method completion surface. `Paths::tempFor()`
  is removed in favor of `temp($name)` plus explicit `Fs::ensureDir()` when the
  directory must exist, keeping path construction separate from filesystem side
  effects. See [the migration guide](UPGRADE.md).
- **Breaking:** convention routing now diagnoses object-typed action parameters
  before consuming URL segments. A required service or context parameter no
  longer becomes a misleading missing-segment `404`; the programming error is
  authoritative and names the constructor move. See [the migration guide](UPGRADE.md).
- **Breaking:** `Fs::putFile()` now returns `void` and throws `Kaly\Ex` when a
  write fails or is incomplete, rather than asking callers to check a boolean.
  `Fs::removeDir()` still treats a missing directory as a no-op, but now throws
  when the target is an existing non-directory or a removal operation fails. See
  [the migration guide](UPGRADE.md).
- **Breaking:** `Fs::getFile()` now throws `Kaly\Ex` when a file cannot be read
  instead of returning `''`. An empty existing file still returns `''`; optional
  reads should use an explicit `is_file()` decision at the call site. See
  [the migration guide](UPGRADE.md).
- `lekoala/kaly-tpl` is now the zero-configuration default renderer when installed:
  Kaly lazily binds a debug-aware `Kaly\Tpl\ViewEngine` service after module and
  `configure()` choices, then creates a `KalyTplRenderer` around that same service.
  Container callbacks can opt into engine features such as managed template docblocks,
  explicit `ViewEngine` definitions are respected, and explicit renderer bindings still
  win. Unnamespaced controller views belong to the rendering module
  (`View::of('page')` renders `@shop/page`) when the renderer can locate templates,
  with explicit namespaces unchanged and no silent fallback to a same-named root template.
- **Breaking:** `Paths::publicDir()` is renamed to `Paths::public()` so all
  conventional path methods share the same naming contract, including optional
  file segments. No alias is kept before 1.0; see [the migration guide](UPGRADE.md).
- `Paths::data()` joins paths below the conventional persistent-data directory.
  The documented path lifetimes distinguish `resources()` (files provided by the
  application), `data()` (persistent data produced by the application) and
  `temp()` (disposable runtime data); scaffolded applications ignore `/data/`.
- Modules loaded by an `App` expose their application paths through
  `Module::paths()`. `Paths` gains `base()` and optional path segments on its
  directory methods (`data('blog.sqlite')`, `temp('cache')`,
  `resources('lang', 'fr.json')`).
  `Module::dir()`, `srcDir()`, `templatesDir()` and `assetsDir()` accept the
  same optional path segments for module-local files.
- `vendor/bin/kaly` now provides development-only scaffolding: `init` creates a
  minimal conventional application and `make:module` creates a module with its
  Composer autoloading, without introducing a runtime CLI or overwriting
  existing application files. The generated application has a single
  `public/index.php` entry point, also used as PHP's built-in server router;
  serving uses the direct `php -S` command and the generated index action keeps
  a precise `string` return type.
- `make:script` now scaffolds ordinary self-documenting CLI scripts in `bin/`
  without modifying `composer.json`: the generated `Args::cli()` boundary owns
  the description and `--help` output, direct `php bin/...` invocation is the
  execution path, and no autoload refresh is needed. Scaffolder commands declare
  their own exact options and generate command-specific `--help` before any file
  or Composer mutation.
- Scaffolding commands now print concrete next actions after a successful
  generation, using the generated paths and direct PHP commands. Generated
  modules and scripts no longer include unused imports, artificial work
  comments or documentation-shaped boilerplate beyond the few conventions that
  are not evident from the code.
- The repository carries an optional root `package.json`/`bunfig.toml`
  experiment for contributors who already use Bun. It mirrors the direct
  validation commands without becoming a required runner, changing CI or entering
  Composer distribution archives; scaffolding documentation describes the same
  application-level convention as explicitly opt-in and not yet generated.
- **Breaking:** `Args` declarations are exact input contracts. Declared
  positionals are required, extra positionals are rejected, positional values can
  be read by name, `help` is reserved as the conventional flag, and invalid user
  input throws `Kaly\Util\ArgsInputException` rather than a plain `Kaly\Ex`.
  `Args::cli()` adds automatic help, short input errors and exit-code conventions
  while `Args::parse()` remains a pure parser. See [the migration guide](UPGRADE.md).
- **Breaking:** `Env::parse()` now uses Kaly's strict dotenv scanner rather than
  PHP's INI parser. The format is a textual representation of server environment
  variables, not a shell-like configuration language: inline `#` comments, literal
  semicolons, single quotes, multiline quoted values, duplicate keys and escape
  sequences follow the documented grammar, while shell `export` prefixes are
  rejected. `Env::parseString()` exposes the same pure parsing operation. Loading
  precedence, typed accessors and the absence of `putenv()` are unchanged. See
  [the migration guide](UPGRADE.md).

## 0.19.0 - 2026-12-04

- The README and bundled application-development skill now describe the
  composable ecosystem, native convention routing, typed input and validation,
  civil values, translation contracts, feedback primitives and the optional
  `routes.php` module file.
- Composer distribution archives now include `docs/`, so the installed source,
  documentation and bundled application-development skill stay version-aligned
  and accessible offline.
- `InputMapper` now rejects contradictory query string and parsed body values
  even when the input DTO ignores that key, matching the documented merge
  contract. Equivalent duplicates and ordinary ignored fields remain accepted.
- `Kaly\Core\Feedback` adds experimental `MessageType`, `Message` and `Flash`
  primitives for ordered user feedback. Messages preserve literal and
  catalog-backed content for presentation-time translation, while `Flash`
  stores serialization-safe arrays under a configurable key, discards malformed
  persisted rows and consumes valid messages explicitly once.
- `UrlView::for()` exposes conventional controller/action URL
  generation in templates, using the locale bound to the render.
  Named route generation through `$url(...)` remains unchanged.
  
## 0.18.0 - 2026-12-03

- `App::addAssetSource()` lets packages contribute a browser-ready asset
  directory before boot without replacing the application and module
  namespaces. Contributions merge into the immutable registry shared by
  `Assets`, `AssetServer` and `AssetPublisher`; identical directories are
  idempotent and conflicting namespaces fail explicitly.
- `AssetSources::with()` exposes the same additive immutable primitive for
  direct composition. A custom `AssetSources` container definition remains a
  full replacement and cannot be combined with `addAssetSource()`.
- The views documentation now recommends kaly-tpl `^0.6` and uses the
  decamelized module namespace convention in template examples.

## 0.17.1 - 2026-12-02

- `TestClient::createRequest()` preserves the original URI query string when no
  `query` option is given, while still exposing the parsed query parameters.
  Rebuilding only happens when the caller merges query parameters.

## 0.17.0 - 2026-12-02

- `UnsupportedMediaTypeException` (415) and `NotAcceptableException` (406)
  complete the HTTP exception family for representation policy.
- `TestClient::createRequest()` builds the initial PSR-7 request without
  sending it, and `TestClient::send()` sends a caller-owned PSR-7 request.
  `request()` keeps its redirect, cookie and upload behaviour. Query parameters
  carried directly by the URI now reach `getQueryParams()`, and options merge
  over them.

## 0.16.1 - 2026-12-02

- `JsonBodyParser` now keeps the request body readable for a non-seekable
  stream: it buffers the bytes through an injected PSR-17 stream factory, and
  refuses the request before reading anything when no factory is configured.
  A seekable body is rewound before parsing. The documentation also states
  that `allowArrays` constrains only the bodies the middleware decodes.

## 0.16.0 - 2026-12-02

- `Kaly\Http\Middleware\JsonBodyParser` decodes JSON request bodies into the
  PSR-7 parsed body, for typed `RequestInput` actions on any runtime. It is an
  opt-in routed middleware, leaves non-JSON and already parsed requests
  untouched, preserves the raw stream, refuses malformed, empty, scalar and
  `null` documents with a 400, and can refuse arrays when an operation only
  accepts an object. `BadRequestException` now accepts a previous exception.
- `Lists::nonEmptyStrings()` drops only empty strings while preserving
  whitespace and `'0'`. `Lists::split()` can preserve whitespace inside
  segments with `trim: false`, and both methods expose `non-empty-string`
  list types to static analysis. `RoutePath::segments()` uses the stricter
  contract.

## 0.15.1 - 2026-12-02

### Fixed

- `.env` files accept full-line `#` comments, including commented-out
  assignments such as `# SENTRY_DSN=...`, instead of treating them as
  variables. Parsing still reports the original file line on a syntax error.

## 0.15.0 - 2026-12-02

- **Breaking:** Kaly now discovers `routes.php` next to each module's `config.php`
  and runs it after the config. Remove manual inclusions to avoid declaring the
  same routes twice. See [the migration guide](UPGRADE.md).

## 0.14.0 - 2026-11-30

- **Breaking:** five list helpers move from `Kaly\Util\Arr` to
  `Kaly\Util\Lists`: `filterList()` → `filter()`, `nonNullList()` → `nonNull()`,
  `instancesOfList()` → `instancesOf()`, `uniqueList()` → `unique()` and
  `splitList()` → `split()`. See [the migration guide](UPGRADE.md).
- `Arr::indexBy()` rejects duplicate keys after PHP key normalization.
  `Arr::groupBy()` collects values into ordered lists under their derived keys.
  `Arr::mapAssoc()` now exposes its key and value types to static analysis.
- `Assert::that()` throws `Kaly\Ex` for a false condition, including when PHP
  assertions are disabled.
- The JSON documentation explains object keys, invalid UTF-8 substitution and
  partial encoding output.
- `Kaly\Time\CivilTimeOfDay` and `CivilDateTime` provide native types for
  wall-clock times and local date-times. Their canonical strings preserve up
  to nine fractional digits through comparison and JSON serialization. Both
  work directly with `InputMapper` and the civil contracts in kaly-tpl.

## 0.13.1 - 2026-11-29

- `CivilDate` arithmetic rejects a move beyond the supported range before calling
  PHP's date arithmetic. An extreme year move could wrap back into `0001-9999`
  (`+584554049254 years` returned `2026-02-22`), so conservative day, month and
  year bounds now reject it up front. The final range check stays.

## 0.13.0 - 2026-11-29

- **Civil dates through `kaly-contracts`.** The default `InputMapper` now maps
  any concrete class implementing `ParsableCivilDateInterface`,
  `ParsableCivilTimeOfDayInterface` or `ParsableCivilDateTimeInterface`, and
  accepts an already-built instance as is. The Brick-specific branches are
  removed: Brick, Carbon and Tokei remain possible implementations, not
  dependencies. `brick/date-time` leaves `require-dev` and `suggest`.
- `Kaly\Time\CivilDate` is the native implementation of the date contract:
  `YYYY-MM-DD` between `0001-01-01` and `9999-12-31`, zone-independent
  comparison, day/month/year arithmetic with PHP's rollover, `fromInstant()`
  and `startOfDayIn()` as the two zone-explicit bridges, `Stringable` and
  `JsonSerializable`. `startOfDayIn()` returns the first instant of the day,
  including a repeated historical midnight, and raises `Kaly\Ex` for a day the
  zone skipped entirely.
- A civil target that is an interface, an abstract class or implements more
  than one parsable civil contract is a programming error, reported even when
  the field is absent or nullable.
- `lekoala/kaly-contracts` moves to `^1.2` and `lekoala/kaly-tpl` to `^0.6`.

## 0.12.0 - 2026-11-28

- **Optional civil date input.** When `brick/date-time` is installed, the
  default `InputMapper` builds `LocalDate`, `LocalTime` and `LocalDateTime`
  from the HTML `date`, `time` and `datetime-local` representations. The
  values carry no timezone, so mapping never applies the PHP default timezone
  or converts an instant. Invalid values stay 400 mapping errors; business
  rules stay 422 validation errors.
- The accepted shapes are explicit: four-digit years, `YYYY-MM-DD`,
  `HH:MM[:SS[.fraction]]` and `YYYY-MM-DDTHH:MM[:SS[.fraction]]`. Brick then
  validates leap years and month lengths. Without the package the three types
  remain unsupported, as before.
- `lekoala/kaly-tpl` dev dependency moves to `^0.5`, which formats the same
  civil types in templates without applying the display timezone.

## 0.11.0 - 2026-11-28

- **Breaking (named arguments):** `Arr::filterList()` accepts any array
  (`array<array-key,T>`), not only a list, and its first parameter is renamed
  `$values`. Associative keys are discarded and the result is still a
  reindexed `list<T>`.
- `Arr::nonNullList()` removes only null values and returns a `list<T>`;
  `false`, `0` and `''` are preserved.
- `Arr::instancesOfList()` keeps instances of a class or interface from any
  array and returns a `list<T>`. `Types::instancesOf()` delegates to it and
  keeps rejecting non-list inputs.
- `Arr::uniqueList()` deduplicates int, string and enum values by strict
  equality, preserving the order of first occurrence. It is deliberately not
  a drop-in replacement for `array_unique()`: `1` and `'1'` stay distinct, and
  unsupported values raise `Kaly\Ex`.
- `Types::nonEmptyStringOrNull()` narrows a present, non-empty string;
  `Types::stringsOf()` and `Types::arraysOf()` narrow the elements of a
  decoded list without a local `@var` assertion.
- The utilities keep three responsibilities: `Types` narrows, `Cast` converts,
  `Arr` transforms.

## 0.10.0 - 2026-11-28

- **Breaking (dependency upgrade):** Kaly requires `lekoala/kaly-di` `^0.6`.
- **Breaking (dependency upgrade):** `Kaly\View\Adapter\LatteRenderer` requires
  `latte/latte` `^3.1`. The adapter cannot be loaded with Latte 3.0, whose
  `Latte\Loader` still declares the deprecated `isExpired()`, so Kaly declares a
  conflict with `latte/latte` below 3.1.
- `App::errorHandling(false)` lets a host runtime or another framework keep
  ownership of PHP's global error handling. Kaly then leaves
  `error_reporting`, `display_errors`, `display_startup_errors` and the
  installed handler untouched during boot and shutdown. The default is
  unchanged.
- **Breaking (contract):** `Kaly\Core\Kernel` and `App::kernel()` are internal.
  The kernel is the fixed request cycle built by `boot()`, not an extension
  point; applications use `handle()` or `run()`. This closes the accidental
  exposure of the internal `Hooks` type through the kernel constructor.
- CI covers the production path: the suite runs with `zend.assertions=-1`
  (`composer phpunit:prod`) and another job installs the lowest compatible
  dependencies (`composer update --prefer-lowest`). Diagnostics that depend on
  assertions are skipped in production mode; the same mistakes are still
  detected at first resolution.
- A deterministic public API snapshot is committed at
  `tests/Contract/fixtures/public-api.json`. `composer api:dump` regenerates it
  from `src/` and `composer api:check` (run in CI) fails when a stable symbol
  changes shape without the snapshot being reviewed. `@internal` and
  experimental symbols are excluded. The snapshot also captures contractual
  PHPDoc generics, and the generator has its own fixture tests for exclusions,
  protected members, signature changes and internal type leaks.
- **Breaking:** `Kaly\I18n\LocaleResolver` is `final readonly`; its
  `setDefaultLocale()` and `setAllowedLocales()` setters are removed. Configure
  it through the constructor, or let `App::locales()`/`APP_LOCALES` build it.
- **Breaking:** application locales are validated when they are configured. A
  malformed locale, or two spellings of the same locale after normalization
  (`fr-BE` and `fr_BE`), raises `InvalidArgumentException` instead of letting
  the router and the resolver read the configuration differently.
- The DI guide shows how to configure constructor arguments per binding with
  versions of kaly-di after 0.5 and how to reset a service's configuration
  during replacement. See `UPGRADE.md` for the removal of kaly-di's
  provenance labels and `sourceFor()`.
- The public API snapshot generator resolves `self` and `parent` against the
  declaring class, so the committed snapshot is identical on PHP 8.3, 8.4, 8.5
  and 8.6. CI runs the suite on each of those versions.

## 0.9.0 - 2026-11-18

- **Breaking:** the view contracts come from `lekoala/kaly-contracts` 1.1.
  `Kaly\View\RendererInterface`, `TemplateLocatorInterface` and
  `TemplatePathRegistryInterface` keep the `Kaly\View` namespace, but
  `render()` now takes `(string $template, array $data = [], array $shared = [])`:
  the page's data and the render's shared capabilities travel as two arrays, and
  when a renderer is called directly, a shared name wins over a page local.
  `RenderEnvironmentInterface` is removed: the reserved-name policy lives once
  in `ViewResponder`, which rejects page data colliding with a capability before
  the engine runs. The adapters no longer repeat the check. See `UPGRADE.md`.
- **kaly-tpl adapter:** an HTTP failure thrown inside a template keeps the status
  it chose. kaly-tpl wraps every application exception in a `ViewException`, so
  `KalyTplRenderer` surfaces an `HttpExceptionInterface` from the wrapped chain
  instead of letting a deliberate 404 answer as a render error (500). Locked by an
  end-to-end request test.
- **kaly-tpl adapter:** an optional `formatterFor` callback maps the locale of the
  render's `i18n` capability to the `ValueFormatter` of that render (kaly-tpl
  0.4), so a multilingual worker formats dates and money in the locale of the
  request without mutating the shared engine. The engine default is unchanged
  without the callback. **Breaking (Composer):** kaly-tpl remains optional, and
  versions below 0.4 are incompatible with Kaly 0.9.
- `Kaly\Core\RenderEnvironment` is the typed capability bag of a render: its
  `variables()` keys are the reserved names. The `RESERVED` constant and
  `assertCompatible()` method are removed.

## 0.8.0 - 2026-11-18

- **Breaking (dependency upgrade):** Kaly requires `lekoala/kaly-di` `^0.5`.
  `Kaly\Di\Container` is final, and `Injector` rejects signatures with
  by-reference parameters and checks the types of supplied arguments even when
  PHP assertions are disabled. See `UPGRADE.md` for migration details.
- **Behavior change:** generating an url with a path parameter that is exactly
  `.` or `..` throws `RouteGenerationException` (`url()` and `urlFor()`), since
  clients remove dot segments. Values merely containing dots, and query string
  parameters, are unaffected.
- `RoutePath::encode()`, the counterpart of `decode()`, for application url
  generators. The routing guide documents that custom resolvers receive raw
  segments, and how to generate the url of a page a resolver answers.
- `TableResolver` and `ConventionResolver` are marked `@internal`.
- The testing guide documents `App::shutdown()` to restore the error handler
  installed by `boot()`.
- The persistence guide covers migrations, seed data and the test database,
  including when a rollback is not a valid reset.
- A new events guide: explicit call, PSR-14, tasks and transactional outbox,
  chosen by what the reaction must guarantee.
- `AssetPublisher::prune()` keeps the live version when its build number is
  numeric: PHP turned the directory name into an integer array key, so the
  comparison with `.version` never matched and a rolled-back build was removed.
- Route table compilation normalizes methods and canonical patterns once per
  path instead of once per pair: an 800-route table now compiles in ~4 ms
  instead of ~500 ms.
- `FileLogger` interpolates only the placeholders a message contains and
  describes a response by its status and headers, so logging never consumes or
  closes the response body and an unused context value is never converted.
- A HEAD response replaces its body without closing the original stream: a
  handler that keeps and reuses a response in a worker now serves the next GET
  intact, while an unowned body is still released.
- A route whose action cannot receive the path parameters no longer contributes
  to a 405 `Allow` header: the request is a 404 for that route and the next
  resolver can answer it.
- Collecting a 405 `Allow` header no longer evaluates another route method's
  default values: a default object is constructed only when its own method
  matches the request.
- Generating an url with a boolean argument now writes `1` or `0`: `(string)
  false` is empty, so the segment disappeared and `false` produced an url no
  route matched.
- Asset urls encode each path component: a file named `logo#2.svg` is now
  reachable through its generated url instead of being cut at the fragment.
- `Translator::setPaths()` and `addPath()` invalidate the merged catalogs, so a
  new path takes effect and a removed path stops answering; entries added with
  `addToCatalog()` are kept aside and re-applied. An addition updates an
  already loaded catalog in place, so stable paths never reload their files.
- `FileLogger` accepts a `Stringable` message, as its PSR-3 interface promises,
  and interpolates it as a string.

## 0.7.0 - 2026-11-14

- **Breaking (Composer only):** `Kaly\Task\TaskDispatcher` and
  `ScheduledTaskDispatcher` move to `lekoala/kaly-contracts`, required by Kaly.
  Namespaces and signatures are unchanged; update `kaly-tasks` in the same
  `composer update`.
- A stability policy (`docs/versioning.md`): tiers, derivation of the public
  surface, supported versions, behavioral stability and the detection ladder.
- Mago Guard covers `Auth`, `Validation`, `Debug` and `Task`.
- An optional, exclusive `routes.php` convention for the routing of a module,
  required explicitly from `config.php`.
- A service defined by two modules fails at boot naming both modules; a missing
  route middleware names the route; `urlFor()` in a module without convention
  names `withoutConventionRouting()`.

## 0.6.0 - 2026-10-26

- Add `Kaly\Task\ScheduledTaskDispatcher`, extending the minimal `TaskDispatcher`
  with optional `?DateTimeImmutable $notBefore`. Implementations guarantee future
  deadlines; applications request this capability explicitly through injection.
  `TaskDispatcher` and `DirectTaskDispatcher` keep their existing API.
- `RecordingTaskDispatcher` implements `ScheduledTaskDispatcher`, records future
  tasks and runs only eligible tasks with its injectable PSR-20 clock.
- Document the two capabilities, shared container bindings and a scheduled
  Messenger adapter requiring a transport that honors delayed delivery.

## 0.5.1 - 2026-10-26

### Changed

- **Breaking:** `NativePhpSession::checkSessionCanStart()` and `cookieDefaults()`
  are private implementation details; use the session provider and the instance's
  `getCookieParams()` for session lifecycle and cookie configuration.

### Fixed

- `TestClient` URL-encodes cookie values when building request headers, so
  decoded spaces, plus signs and delimiters survive subsequent requests.
- Native PHP sessions keep response cookie attributes on the session instance,
  so starting storage no longer leaks cookie defaults into later requests.
- `Translator` indexes catalog filenames once per path, so locale fallbacks
  no longer repeat directory scans or retain entries for missing locales.

## 0.5.0 - 2026-10-23

### Added

- `Kaly\Debug\OpcacheStatus` reports the production problems of the opcache
  serving the request (disabled, full, restarting, memory, interned strings or
  keys nearly exhausted, wasted memory, restarts, low hit rate), each naming the
  directive to change, and its raw metrics (bytes, counters, timestamps,
  preloaded classes and memory) for a health route or monitoring.
- `Kaly\Core\Preload` records the files an application loads (boot plus
  optional GET paths, a path answering 4xx or 5xx fails the recording) and
  writes them atomically as an `opcache.preload` script that only compiles
  them, relative to its location: a file depending on the bootstrap (alias,
  conditional declaration) or removed since the recording never fails the pool
  startup. Run it in a dedicated CLI process.
- A production guide: Composer flags, opcache settings, deploy resets and
  preloading. Over HTTP with a shared opcache, a classic request costs ~0.73 ms,
  ~0.69 ms with preloading and ~0.31 ms in a worker; for an application loading
  ~1,700 classes per request, ~2.2 ms, ~1.5 ms and ~1.3 ms.
- `Env::parse()` parses and validates a `.env` file without touching the
  environment, eg to check the versioned `.env` in a test.
- `Kaly\Util\Args` parses the arguments of a CLI script against declared flags
  and value options, and throws `Kaly\Ex` on unknown, repeated or malformed
  options. See the console recipe.
- A transactions recipe: a minimal PDO unit of work, observation, and the
  advanced capabilities (join, savepoint, rollback-only) left to the application.
- The security guide documents the trust boundary of signatures and a staged
  secret rotation with two `Hmac` instances.
- Cookies and file logs accept the application clock.

### Changed

- **Breaking:** middleware registries lock after boot; register middleware before
  boot or in an `onBoot()` hook.
- **Breaking:** module template namespaces use the module id
  (`Booking` → `@booking`, `TestModule` → `@test-module`).
- **Breaking:** `ForbiddenException`, `NotFoundException` and
  `TooManyRequestsException` no longer accept a configurable status; their
  optional previous exception follows the message.
- **Breaking:** framework failures in Asset, I18n and Util now use `Kaly\Ex`
  instead of native argument/runtime exceptions.
- **Breaking:** conventional invokable urls omit the `__invoke` action segment:
  `/slug/hello` replaces `/slug/__invoke/hello`. The literal `__invoke` remains
  available as an ordinary action argument, and is never consumed as an action
  name.
- **Behavior change:** `Str::camelize()` preserves existing interior capitals
  and underscores, and handles Unicode initials and empty words safely.
- **Behavior change:** application locales use lowercase hyphenated tags.
  Isolated array sessions ignore incoming ids, and the memory session provider
  restores only known ids.
- `App` automatically loads `.env.local` before `.env`, preserving existing
  environment values. `IGNORE_DOT_ENV=1` or `loadEnv: false` skips both files.
  The PHPUnit configuration disables all env file loading by default.
  Version `.env` with safe defaults and ignore `.env.local` for local secrets.
  **Behavior change:** an existing `.env.local` is now loaded automatically;
  review its contents when upgrading and remove secrets before tracking `.env`.
- Controller reflections are reused through the DI cache.

### Fixed

- Locale negotiation works again when `APP_LOCALES` is set without url prefixes:
  the router still attaches the default locale to every route, but only an
  explicit route locale (`localeExplicit`) now wins over an incoming middleware
  and `Accept-Language`.
- A declared route whose action signature can never be satisfied is a
  declaration error when the table compiles instead of a silent `404`: an
  unsupported object parameter (anything but a trailing `RequestInput`), a
  required scalar with no placeholder or default, or a placeholder no action
  parameter accepts.
- `Env::load()` validates the whole file before writing any value: an invalid
  key at the end of the file no longer leaves the previous ones loaded.
- `.env` errors name the file, and a syntax error keeps the line reported by PHP.
- `Str::truncate()` counts characters instead of bytes, so it no longer cuts a
  multibyte character in half, and trims surrounding whitespace.
- Static routes precede dynamic routes at equal priority, and static path
  characters match literally. Regex constraints are validated at compilation.
- Conventional canonical redirects handle numeric and mixed-case segments,
  target the correct segment after a repeated prefix, and keep `index` available
  as an invokable argument. Generated urls omit empty query strings.
- Translation fallbacks use a finite search and the application default locale,
  and nonexistent catalogs are not cached. Errors can be translated before
  routing while preserving their original exception type.
- Regional translation catalogs share a locale identity across case and
  underscore/hyphen spellings, both in memory and on disk. Two files for the
  same domain and locale in one translation directory are rejected instead of
  choosing one implicitly.
- Responses below 400 bypass problem JSON and diagnostic/error pages, and 401
  responses support custom error pages.
- Composer PSR-4 module detection normalizes paths and supports arrays of paths.
- A JSON request body no longer overrides a response content type refusal.
  Specific content/language refusals are respected. Accept and Accept-Language
  weights must be decimal values from 0 to 1 with at most three fractional
  digits; malformed values are treated as refusals.
- WOFF and WOFF2 files use distinct MIME types.
- Input conflicts are limited to DTO fields without duplicate violations, empty
  numeric JSON strings are rejected, and range validation rejects NaN.
- Invalid forwarded host ports are ignored atomically, and IPv4-mapped IPv6
  proxies are recognized against IPv4 networks.
- Numeric M.49 regions are parsed as countries, and locale resolution compares
  locale spellings without case sensitivity.
- `Str::stringify()` retains numeric values and tolerates invalid UTF-8 and
  unsupported JSON values in array contexts.
- Test-client cookies are decoded before replay, multipart redirects retain
  parsed fields and uploads, and asset pruning checks for the version file
  before reading it.

### Security

- `Hmac` rejects an empty purpose like `Secret::deriveKey()`, instead of
  deriving a key from the bare `kaly.hmac:` prefix.
- Malformed session cookies are ignored before native session startup.
- Host and exception response headers are validated. Absolute request targets
  cannot override the SAPI authority or scheme, and locale redirects use a
  relative Location with the configured trailing-slash policy.
- `FileServer` checks forbidden extensions and hidden-path rules on the resolved
  file as well as the requested path, preventing internal symlinks from exposing
  source files, `.env`, `.git` or other hidden paths while keeping public
  `.well-known` files available.
- Translation domains and locales are validated before including catalog files.
- CSRF token lengths are checked before decoding, and Basic credentials are
  compared through fixed-size hashes.
- Log line breaks are escaped to prevent forged entries, and appends are locked.

### Removed

- **Breaking:** `App::bootProfile()` is removed. `profiling()` measures request
  cycles only; time `App::boot()` directly, or use a profiler for a breakdown.
  Boot instrumentation belongs to benchmark tooling, not to the application.

## 0.4.0 - 2026-10-16

### Security

- **Breaking:** a conventional action without a verb suffix only answers
  `GET` and `HEAD`, including `index` and `__invoke`. A write names its verb
  (`savePost`, `removeDelete`, `indexPost` for `POST /cart/`), so a cross-site
  `GET` can never reach it past the CSRF middleware. Other methods get a `405`
  with the `Allow` header of the variants that exist.
- **Breaking:** conventional actions have a single url. The verb suffix is
  never part of it (`/cart/add-post/` no longer reaches `addPost()`), and a
  name ending with a verb takes a suffix (`lastPostGet()` for `/last-post/`).
  Urls are spelled after the declared method name: `urlFor()` generates
  `/typed-int/` for `typedInt()`, other spellings redirect. `HEAD` falls back
  to the `Get` variant. Declaring both `show()` and `showGet()` throws.
- Router redirects (canonical spelling, trailing slash, locale) emit a relative
  `Location`: a forged `Host` or absolute-form request target is never reflected
  into a cacheable redirect.
- `Kaly\Http\Middleware\TrustedProxy` restores scheme, host, port and client ip
  from the `X-Forwarded-*` headers of configured proxies (ip or CIDR).
  `RequestUtils::getIp()` and `HttpContext::clientIp()` return the resolved client.
- Application cookies are `Secure` on https requests unless the `CookiePolicy`
  sets `secure`, like the session cookie.
- `ErrorHandler::isDebug()` is `false` until `configureDefaults()` runs: an
  early `ErrorHandler::handle()` never renders a debug page.
- `SetCookieHeader` refuses a `Domain` or `Path` containing `;` or control characters.
- `FileServer` decodes the request path once through `HttpPath`: files with
  spaces or non-ASCII names are served, ambiguous encodings fall through.
- `ConventionResolver` no longer caches unknown controller classes, which let
  random urls grow a worker's memory.

### HTTP

- A `HEAD` response never carries content, whatever the runtime: the kernel
  runs the whole cycle (outgoing middlewares and commit included, so headers
  match the `GET` ones), then drops the body without reading it. An existing
  `Content-Length` is kept, a missing one is never computed. Terminate hooks
  see the bodyless response. `Kernel` takes a `StreamFactoryInterface`.
- **Behavior change:** declared `GET` routes answer `HEAD` (it was a `405`). A
  route declaring `HEAD` itself wins whatever the declaration order, and a
  `405` lists `HEAD` along with `GET`.

- `Kaly\Util\Dates::compareDate()` compares civil dates in each object's own
  timezone, ignoring time without converting timezones or modifying the inputs.

- `Kaly\Http\ConditionalRequest` evaluates GET/HEAD cache revalidation for an
  existing, selected and authorized representation that otherwise returns 200.
  It supports weak ETag comparison, lists, standalone wildcards and all three
  HTTP date formats, with an injected clock for RFC 850's 50-year rule.
  Malformed `If-None-Match` suppresses date fallback; higher-priority
  `If-Match`/`If-Unmodified-Since` conservatively prevent a 304 decision.
  Validator generation, response construction and cache policy remain application-owned.

- Opt-in native request profiling through `App::profiling()`, with per-cycle
  `HttpContext::profile()` durations and counts for routing, controller, JSON
  serialization, view, commit and response production. `App::bootProfile()`
  keeps boot separate.
  `App::profiling(serverTiming: true)` exports completed durations, including
  commit and request, to browser DevTools after response production.

### Tasks

- `Kaly\Task\TaskDispatcher` submits a task: a plain invocable object whose
  constructor carries the data and whose `__invoke()` receives services from
  the Injector. No interface, attribute or handler registry. `dispatch()`
  promises neither deferred execution, nor durability, nor transactional
  atomicity: each engine documents its guarantees. Kaly registers no engine.
- `Kaly\Task\DirectTaskDispatcher` runs the task immediately and propagates
  its exceptions unchanged.
- `Kaly\Test\RecordingTaskDispatcher` records tasks for assertions;
  `runAll()` runs them in dispatch order until the queue is empty.
- `docs/tasks.md` documents the model and a Symfony Messenger adapter.
  [lekoala/kaly-tasks](https://github.com/lekoala/kaly-tasks) provides a
  durable PostgreSQL engine.

## 0.3.0 - 2026-10-09

### Added

- `Kaly\Crypto\Secret` holds the application root secret (at least 32 bytes,
  base64url in `APP_SECRET`) and derives one key per purpose with HKDF-SHA256.
  Neither it nor `Hmac` keeps key material in instance properties, so native
  dumps and Symfony VarDumper never show it; serialization and cloning are
  refused. `App` resolves it from
  `APP_SECRET` on first use and fails with `Kaly\Ex` when the value is missing or
  invalid; nothing is generated silently. `Secret::generate()` creates a value.
- `Kaly\Crypto\Hmac` signs and verifies messages with HMAC-SHA256 under a
  purpose-specific key, in constant time, as base64url text.
- `HttpContext::requestId()` returns a random 128-bit id of the cycle, stable
  until the terminate hooks. `Kaly\Core\Middleware\RequestIdHeader` exposes it
  as `X-Request-Id` (opt-in, register it with `always: true`). An incoming
  `X-Request-Id` is ignored.
- `Kaly\Auth\PasswordHasher` provides an injectable password hashing policy
  with `hash()`, `verify()` and `needsRehash()`, using PHP defaults unless configured.
  Auth and testing recipes cover password creation, login, rehashing and fast fixtures.
- `Fs::ensureDir()` accepts a creation mode (default `0o755`, subject to umask)
  and tolerates concurrent directory creation.
- `TestClient` accepts `files` containing PSR-7 uploaded files, including nested
  and multiple uploads, alongside optional `form` data. The request carries
  `Content-Type: multipart/form-data` unless `headers` sets one, so method
  override and other form-aware middlewares behave as in production. Redirects
  preserve the files on 307/308 and discard them when switching to GET.
- Application time conventions for `ClockInterface`, `Dates`, `FrozenClock`,
  persistence formats and localized template formatting.
- `Kaly\Util\Assert` guarantees expected invariants, returning the narrowed
  value or throwing `InvalidArgumentException`. It does not sanitize, coerce,
  filter, or validate user input: coercion is `Cast`, silent fallback is
  `Types`, and user-facing violations are `Validation\Validator`. Default
  messages name the expected and received types, never the received value.

### Changed

- **Breaking:** `Fs::toDir()` is replaced by `Fs::join(string ...$segments)`.
  Joining trims boundary separators and ignores empty strings while preserving
  `"0"`. Rooted or drive-prefixed segments after the first non-empty segment
  are rejected with `Kaly\Ex`. Paths are joined lexically without resolving
  `.` or `..`.
- **Breaking:** `Fs::relativePath()` returns paths without a leading separator
  and only strips the base at a directory boundary, fixing Composer module detection.
- **Breaking:** `Fs::ensureDir()` throws `Kaly\Ex` instead of a base `Exception`
  when the directory cannot be created.
- **Breaking:** Native sessions no longer rotate periodically or infer persistent
  cookies from POST `_remember`. Removed options `regen_interval`, `expiry_key`,
  `remember_lifetime` and `remember_key` are rejected. Use explicit `lifetime`
  or `CookiePolicy` for cookie duration; use an application provider with a bounded
  ID transition policy for periodic rotation. Explicit login/logout rotation
  continues to invalidate the old ID immediately.
- **Breaking:** `NativePhpSession::close()`, `destroy()` and `discard()` throw
  `Kaly\Ex` when PHP fails to write, destroy or abort the storage instead of
  failing silently, and `setId()` refuses to replace the id of an active session.
- **Behavior change:** Session reads (`get()`, `has()`, `all()`) and removals
  (`remove()`, `clear()`, `pull()`) no longer create storage or emit a cookie
  when no session exists. Native and in-memory sessions remain lazy until a
  write or id regeneration; reads still load sessions identified by cookies.
- **Behavior change:** `Str::slug()` preserves hyphens next to digits, including
  `hello-world-2`, and preserves the string `0`. Existing numeric slugs may change.
- `FileServer` and `Assets` reject drive-prefixed paths (`C:...`) like other
  rooted paths.

### Fixed

- Debug page source excerpts no longer insert blank rows between code lines;
  aligned line numbers, a bordered code block and row hover improve readability.
- Native PHP session instances can no longer adopt or release another instance's
  active storage. The kernel closes storage after terminate hooks and on
  exceptional exits, clearing the native id and data between worker cycles.
- Native `destroy()` invalidates persisted storage even before the first read
  or after `close()`, preventing authenticated session-cookie replay.
- `Fs::removeDir()` removes symlinks and Windows junctions without traversing
  their targets, including when the link is the directory being removed.
- Asset publishing preserves complete filenames when the source is a filesystem root.
- `Fs::getFile()` and `Fs::contentType()` keep their documented fallbacks for
  unreadable files when Kaly's error handler is enabled.
- `Fs::dir()` preserves Unix, Windows drive and UNC roots.
- The default `ClockInterface` and `SystemClock` resolve without configuration:
  the timezone parameter defaults explicitly to PHP's default timezone instead
  of attempting to autowire `DateTimeZone`.

## 0.2.0 - 2026-10-08

### Added

- `App::default()`: the recommended Kaly application profile (`Remove` with
  locale prefixes) on top of the neutral `App::create()` primitives
  (`Preserve`, no prefixes). `url()` and `urlFor()` always produce the
  canonical form of the `TrailingSlash` policy, so a generated url matches
  its route directly without a canonicalization redirect.
- `App::routing(TrailingSlash $trailingSlash = TrailingSlash::Preserve, bool $localePrefixes = false)`.
  `Kaly\Router\TrailingSlash` (`Add`, `Remove`, `Preserve`) replaces the
  trailing-slash booleans in `Router`, `ConventionResolver` and
  `RedirectUris`; `/` never redirects and `Preserve` keeps the declared
  spelling on generation.
- `Kaly\Core\Middleware\RouteLocale` projects a `{locale}` route placeholder
  onto the request locale: supported values apply, unsupported ones are a 404,
  incoherent declarations throw `Kaly\Ex`.
- `Kaly\Http\HttpPath` (fail-closed URI inspection, never canonicalizing) and
  `Kaly\Http\SensitivePathPolicy` backing the renamed
  `Kaly\Http\Middleware\PreventSensitivePathAccess`.
- `TestClient` keeps response cookies sufficient for session testing plus
  `followRedirect()`, bounded `maxRedirects`, explicit `cookies` and
  `clearCookies()`; `Kaly\Test\MemorySessionProvider` persists sessions across
  cycles in tests. Cookie attributes (domain, path, secure, expiry) stay out
  of scope by design.
- Recipes under `docs/recipes/`: Doctrine (per-operation factory), Cycle,
  Symfony Translator, console and cron. Stateful resources stay per operation
  with explicit transactions and closing; no request-scope container is added.
- Render environment separation: `RendererInterface::render()` takes an
  optional `Kaly\View\RenderEnvironmentInterface` alongside page data, so the
  six reserved capabilities (`i18n`, `url`, `asset`, `auth`, `csrf`, `csp`) can
  never be silently replaced by view data. `Kaly\Core\RenderEnvironment`
  composes the typed capabilities, `Kaly\Router\UrlView` and
  `Kaly\Asset\AssetView` replace the raw url/asset closures, and the Twig
  adapter installs a small stateless Kaly extension (`trans` filter, `url()` and
  `asset()` functions) with explicit conflict detection. `RenderVariables` is
  removed: a collision with a reserved name is now a `Kaly\Ex`, and the six
  capabilities stay isolated across concurrent renders. Twig `include ... only`
  usage is documented.

- Strict web date parsing through `Kaly\Util\Dates`: `isDate()` / `isTime()` /
  `isInstant()` validators plus throwing (`date()`, `instant()`, `at()`) and
  nullable (`tryDate()`, `tryInstant()`, `tryAt()`) factories returning
  `DateTimeImmutable`. `Y-m-d` dates resolve at midnight and `at()` combines a
  date with an `H:i` or `H:i:s` time (missing seconds default to `00`), both in the PHP default timezone unless an explicit
  one is given; `instant()` requires an RFC 3339 string with an explicit
  offset (`Z` accepted in either case, fractional seconds up to microseconds,
  no leap seconds). `isDate()` is timezone-independent while `date()`
  guarantees a real local midnight: days whose midnight is skipped by a DST
  transition are rejected rather than normalized. Invalid values
  return `null` from `try*` or throw `InvalidArgumentException`, while an
  unknown timezone string always throws `DateInvalidTimeZoneException`, even
  for an invalid value. A [Utilities](docs/utils.md) page maps the
  `Kaly\Util` / `Kaly\Clock` foundations; the PHP docblocks stay the
  reference.
  `Dates::timezone()` centralizes the `DateTimeZone|string|null` resolution
  (empty string falls back to UTC) and `SystemClock` now delegates to it.
  Richer needs stay out of scope: `brick/date-time`, `bakame/tokei` and
  `nesbot/carbon` are listed in `suggest`.

- `Types::instancesOf($value, $type)` narrows a mixed list to instances of a
  class or interface, including subclasses, preserving object identity and
  order while reindexing. Non-list inputs return an empty list.

- Application error views through `Kaly\Core\ErrorViewInterface`, rendered by
  `ViewResponder` with the same request helpers as controller views. Bind the
  interface to select templates for production HTML errors; returning `null`
  retains the standard response. Explicit bodies/formats, JSON and debug take
  precedence. Status and headers are preserved; rendering failures are logged
  and fall back without recursive error rendering.
- `Kaly\Http\ErrorPageInterface` provides the runtime-independent HTML fallback
  used by `ExceptionHandler`; Core bridges error views to it automatically.
- `Kaly\Http\Exception\TooManyRequestsException` (429, empty public body,
  optional `Retry-After`) so a throttle renders through `ErrorViewInterface`
  like the other silent client errors.
- `Kaly\Core\ViolationMessageResolver` composes `Validation` and `I18n` to
  resolve one violation message with its fallback; `LocalizedExceptionHandler`
  now uses it, so an adapter no longer reinterprets
  `messageId`/`domain`/`fallback`.

- A consumer-facing `kaly` agent skill in `skills/kaly/`, with focused
  references for application structure, HTTP/routing, DI/runtime,
  views/i18n and auth/security. Included in Composer packages; activation
  instructions are in `README.md`.

- Request authentication:
  - `HttpContext::auth()` carries the current request identity through
    `Kaly\Auth\Authentication`.
  - Principals are application-defined objects; Kaly imposes no user interface
    or role model.
  - `Kaly\Auth\PermissionSet` provides the closed permission set
    (`allows()` / `any()` / `all()`).
  - `Kaly\Auth\SessionAuthentication` manages the `_auth` session reference,
    login/logout and session id rotation.
  - Templates observe the current identity through the reserved `auth` variable
    (`Kaly\Auth\AuthView`).

- HTTP authentication primitives:
  - `Kaly\Http\Authorization` parses Basic and Bearer credentials.
  - `UnauthorizedException` represents a 401 response with a mandatory
    `WWW-Authenticate` challenge.
  - `Kaly\Auth\Middleware\BasicAccessMiddleware` provides a simple HTTP Basic
    gate, intended for uses such as staging protection, without establishing an
    application identity.

- CSRF protection:
  - `Kaly\Http\Csrf\Csrf` provides one session-bound secret, masked differently
    on every render.
  - `Kaly\Core\Middleware\CsrfMiddleware` validates `_csrf` form values or the
    `X-CSRF-Token` header.
  - Invalid tokens result in `InvalidCsrfTokenException` (403).
  - Templates receive the reserved lazy `csrf` variable through
    `Kaly\Http\Csrf\CsrfView`; rendering a view does not create a session until
    `csrf.token()` is actually used.

- CSP nonce support:
  - `HttpContext::csp()` owns one lazily generated nonce per request.
  - Templates receive the exact same object through the reserved `csp` variable,
    allowing the nonce used in markup to match an applicative outgoing
    `Content-Security-Policy` header.
  - CSP and CSRF guidance now lives in the Security documentation.

- Opt-in HTTP method override through
  `Kaly\Http\Middleware\MethodOverrideMiddleware`. POST requests may tunnel to
  `PUT`, `PATCH` or `DELETE` before routing, using either the `_method` form
  field or `X-HTTP-Method-Override`. Conflicting or invalid overrides result in
  `InvalidMethodOverrideException` (400).

- `Json::pretty()` for indented JSON with unescaped slashes and Unicode.

- Typed translation values:
  - `Kaly\I18n\TranslationKey` for an id + domain pair.
  - `Kaly\I18n\Translatable`.
  - `LocalizedTranslator::resolve()`.

- Structured validation:
  - `Kaly\Validation` with `Violation`, `ValidationResult`, `Validator`
    (`notBlank`, `email`, `length`/`minLength`/`maxLength`, `between`,
    `oneOf`, `matches`, `count`, `add`) and `HasValidationResult`.
  - `Kaly\Http\Input\InputResult` from `InputMapper::mapResult()`: submitted
    values, the DTO when it could be built, and the collected result.
  - `problem+json` carries an `errors: [{field, code, message}]` list for
    input (400) and validation (422) failures, translated per violation by
    `Kaly\Core\LocalizedExceptionHandler` when the request locale is
    available.

- Documentation: [Building a Kaly application](docs/application-structure.md)
  describes the recommended module layout, a Mago Guard profile for the layer
  boundaries, the three integration seams, and the domain-error to HTTP mapping.
  [kaly-forms](docs/recipes/kaly-forms.md) documents integrating the
  `lekoala/kaly-forms` companion, now suggested in `composer.json`.

- `Kaly\Http\ContentType::forFile()` resolves the Content-Type of a served file
  deterministically for web extensions (`.css`, `.js`, ...), falling back to
  fileinfo for the rest.

- `Kaly\Core\Paths` is registered in the container, so infrastructure services
  can take it by constructor instead of a hand-built path.

### Changed

- **Breaking:** the default routing policy is `Preserve` without locale
  prefixes: no slash redirect unless configured, and `APP_LOCALES` alone never
  consumes a url segment. Use `routing(TrailingSlash::Add, true)` to keep the
  previous urls; see `UPGRADE.md`.
- **Breaking:** `PreventFileAccess` is renamed to
  `Kaly\Http\Middleware\PreventSensitivePathAccess` and no longer rejects
  dotted application routes (`/sitemap.xml`, `/robots.txt`); sensitive paths
  are rejected fail-closed instead. Update `incoming()` registrations.
- **Breaking:** `localized()` means participation in locale-prefix routing and
  requires `routing(localePrefixes: true)`; route tables with one path per
  locale are allowed without it when their paths distinguish the languages.
  `TableResolver` reports the matched entry locale without prefixes, and
  `RoutePath::join()` preserves a declared trailing slash.
- `Remove` never redirects `/`, and a mount named after a locale is allowed
  when prefixes are disabled.

- **Breaking:** `Kaly\Router\Middleware` (`#[Middleware]`) is removed. HTTP
  policy belongs to routing: declare middlewares with `->middleware()` on a
  route, a group or a module (`$module->middleware(...)`) instead of
   attributes on controllers. `Kaly\Router\RouteMiddlewares` is removed;
  explicit middleware merging and validation moved to `Routes`.
  Replace controller attributes with route declarations; an action with its
  own policy deserves an explicit route.
- **Breaking:** explicit routing takes ownership of an action. Once a
  controller action appears in a route table, convention routing neither
  resolves nor generates a url for it (404 on the conventional path,
  `urlFor()` fails and points at the route name). Custom resolvers claim
  nothing automatically. See `UPGRADE.md`.

- **Breaking:** `RequestDispatcher` now receives `ViewResponder` instead of
  translator, renderer, assets and CSRF dependencies. Update manual construction;
  normal application autowiring needs no changes. Before routing has established
  a locale, error views use `LocaleResolver` negotiation; an unmatched URL prefix
  alone does not establish a locale.

- **Breaking:** `KalyTplRenderer` requires kaly-tpl 0.2 and shares the reserved
  `i18n`, `url`, `asset`, `auth`, `csrf` and `csp` helpers across layouts and
  partials for each render. Remove explicit forwarding of these helpers from
  templates and engine globals to avoid shared-data collisions.
  `RequestDispatcher::VAR_*` constants are replaced by
  `Kaly\View\RenderVariables` constants; see `UPGRADE.md`.

- **Breaking:** validation is structured. `ValidatableInput::validate()` takes
  a `Validator` and collects violations, request input constructors never
  validate, `InputMapper::mapResult()` accumulates mapping errors into a typed
  `InputResult<T>`, and the `final` `InputException`/`ValidationException`
  (sharing the `internal` `ValidationResultException` base) are built from a
  `ValidationResult` with an `errors` list in `problem+json`. An empty result
  can no longer become an exception (`LogicException`). Misconfigured rules
  throw even for `null` values, and one-sided `between()` violations use the
  `between_min` / `between_max` codes.
  `Kaly\I18n\TranslatableValidationException` is removed; see `UPGRADE.md`.

- **Breaking:** `RouteScope` gains `middlewares()`. Modules declare scope-wide
  middleware with `Module::middleware()`, and those middleware are merged ahead
  of route/group/controller/action middleware, including for claims. External
  `RouteScope` implementations must return their middleware list or `[]`.

- **Breaking:** pure middleware classes now live under their domain's
  `Middleware` namespace:
  - `Kaly\Http\Middleware\MethodOverrideMiddleware`
  - `Kaly\Http\Middleware\FileServer`
  - `Kaly\Http\Middleware\PreventFileAccess`
  - `Kaly\Asset\Middleware\AssetServer`

  Middleware that requires `HttpContext` or other Core lifecycle state belongs
  to `Kaly\Core\Middleware`, such as `CsrfMiddleware`.

- **Breaking:** the session cookie is now host-only by default.
  `SessionCookie::deriveOptions()` no longer infers `Domain` from the request
  host. Applications that intentionally share a session across subdomains must
  configure the domain explicitly through `CookiePolicy(domain: ...)` or the
  session provider options.

- **Breaking:** `SessionInterface::regenerateId()` must now either rotate the
  session id successfully or throw; native sessions no longer silently ignore
  a failed `session_regenerate_id()`.

- **Breaking:** `BasicAccessMiddleware` rejects an empty username or password at
  construction. An empty realm remains valid, and realm values are emitted as
  properly escaped HTTP quoted strings.

- **Breaking:** `BasicAccessMiddleware` rejects a realm containing characters that
  cannot appear in an HTTP header. A realm that would previously have produced an
  invalid `WWW-Authenticate` header now fails at construction. An empty realm and
  a realm containing HTAB remain valid.

- **Breaking:** `BasicAccessMiddleware` compares the username and the password on
  every request instead of short-circuiting, so a valid username is no longer
  distinguishable from an invalid one by response time.

- `Authorization` parsing is stricter:
  - multiple `Authorization` header values are rejected rather than merged;
  - authentication schemes must use valid token syntax;
  - Basic credentials reject control characters;
  - Bearer credentials follow the complete `b64token` grammar, including
    optional `=` padding.

- **Breaking:** `PermissionSet` rejects the empty permission, in a set as well as
  in `allows()` / `any()` / `all()`. An empty string, or a string-backed enum
  whose value is empty, throws `InvalidArgumentException` instead of granting a
  permission that matches nothing in particular and `''` in particular.

- `PermissionSet` preserves granted permission strings when iterated and rebuilt,
  including strings that PHP would otherwise coerce to integer array keys.

- Authentication state changes are atomic: permissions are built before
  `Authentication::authenticate()` or `SessionAuthentication::login()` mutate
  existing request/session state. `login()` also rejects an empty identifier,
  which could not later be restored.

- The documented `AdminGuard` pattern is stateless: the current `HttpContext` is
  supplied when checking access rather than constructor-injected, since request
  context injection is reserved for controllers.

- Browser flows protected by HTTP Basic are now explicitly documented as
  CSRF-sensitive: browsers may replay Basic credentials automatically. Explicit
  non-browser Bearer/API clients remain outside that threat model.

- **Breaking:** `Json::decodeMap()` and `decodeMapRelaxed()` now return
  `array<array-key, mixed>` and accept integer-string object keys, which PHP
  converts to integer keys. JSON objects and lists remain distinct.

- **Breaking:** the native translator now matches Symfony's portable subset:
  - missing keys return the id instead of `{{id}}`;
  - parameter replacement matches exact placeholders only;
  - implicit pluralization is removed;
  - `Translator::getBaseDomain()` and `setBaseDomain()` are removed;
  - ambiguous flat-vs-nested translation ids throw;
  - catalogs from multiple paths merge key by key;
  - the translator file cache is removed.

- Request middleware runners now retain their ordered entries across Fiber
  suspensions, so registry changes cannot skip or repeat middleware already in
  flight.

### Fixed

- The localized home generates `/` for the default locale even when declared
  as an explicit `/` route, and the default-locale prefix redirect targets
  `/` instead of an empty `Location` under `Remove`.
- Translated route tables sharing a match pattern without locale prefixes now
  fail at compile time instead of letting generation reach the wrong handler;
  with prefixes they stay disjoint as before.
- `TestClient` replays the parsed body on 307/308 redirects, so form data
  survives `followRedirect()` like the raw body already did.
- `TestClient` resolves relative redirect locations per RFC 3986 (dot-segment
  removal) and refuses anything off-origin: network-path references, scheme
  and effective-port changes, not just host changes.
- `TestClient` keeps the request origin across relative redirects, so a later
  absolute same-origin redirect is not mistaken for cross-origin; a fragment
  reference keeps the base query. Dot-segment removal preserves a trailing
  slash (`/a/b/page` + `.` is `/a/b/`).
- `TestClient` drops the body headers and the stale request cookie
  case-insensitively when a redirect switches to GET.
- `RouteLocale` no longer lets an explicitly declared route locale be
  overridden by the `{locale}` placeholder; a declared locale equal to the
  application default still contradicts a different placeholder. The new
  `Route::$localeExplicit` (default `true`, no effect when `$locale` is null)
  carries the distinction from the routing to the middleware.

- Static files are served with a correct Content-Type on every platform: CSS
  and JS no longer fall back to `text/plain` when fileinfo does (notably on
  Windows).

- The demo registers `FileServer` before `PreventSensitivePathAccess`, so `/app.css` is
  served instead of being rejected by the routing guard.

- Request-scoped identity, CSRF state and CSP nonce remain isolated between
  interleaved request cycles on the same `App`, including Fiber suspensions.

- Bearer parsing now accepts valid `b64token` padding.

- Rebuilding a `PermissionSet` from its iterator no longer changes numeric-looking
  permission strings.

### Removed

- **Breaking:** remove unused `Runner::getRegistry()` / `getBand()` and
  `OutgoingRunner::getRegistry()` / `add()`. Configure outgoing middleware
  through `Registry::outgoing()` instead.

- The internal `RunNextHandler` is removed; runner recursion is private and
  reuses the existing callable adapter.

- **Breaking:** debug mode no longer logs the middleware pipeline automatically
  for every request. Middleware tracking remains available through
  `HttpContext` and on the debug error page; applications can add explicit
  pipeline logging through `onTerminate()`.

- Remove the unused `psr/simple-cache` dependency. Kaly does not require a cache.

## 0.1.0 - 2026-10-02

First tag: a small modular PSR HTTP framework (PSR-7 messages, PSR-11
container, PSR-15 middleware) with convention-based routing, modules and
first-class dependency injection. See UPGRADE.md when updating from an earlier
dev snapshot.

- Restrict the public `/.well-known/` exception to its first path segment;
  hidden files and traversal beneath it remain blocked.
- Reject backslashes in served file and asset paths to prevent hidden-file
  protection bypasses on Windows.
