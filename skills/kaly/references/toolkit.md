# toolkit

Kaly ships small building blocks. Before writing a helper, check whether the
installed version already has it, and read its page in the package's `docs/`.

## Secrets and signatures

- `Kaly\Crypto\Secret` is the application secret, resolved from `APP_SECRET`.
  Never read `APP_SECRET` directly; the raw bytes are not exposed by design.
- `Kaly\Crypto\Hmac` signs what the application issues and verifies itself:
  codes, links, tokens, callback urls. One versioned purpose per use
  (`auth-verification:v1`), built once in a factory. Bind every field in the
  message unambiguously (`json_encode([$id, $email, $code])`), never by
  concatenation.
- Never hash a short code with a plain digest, never compare signatures with
  `===` or SQL equality: load the record, then call `verify()`.
- Expiry, attempt limits and single use stay application rules.
- A third-party signature (webhook from GitHub, Stripe, a support desk) is not
  an `Hmac` use: it follows the provider's secret and encoding. Use its SDK, or
  `hash_hmac()` over the raw body with `hash_equals()`, the secret in its own
  environment variable and never logged.
- Passwords go through `Kaly\Auth\PasswordHasher`, encryption through
  libsodium or a dedicated library. Neither is `Hmac`.

## Debugging and profiling

- `$app->profiling(enabled: ..., serverTiming: ...)` measures routing,
  controller, serialization, view and commit without instrumenting code.
  Export `Server-Timing` in development only; in production, read
  `$ctx->profile?->metrics` in an `onTerminate()` hook for internal logs.
- Record an application operation with
  `$ctx->profile?->record('db', $elapsedNanoseconds)`, measured with
  `hrtime(true)`, not the clock.
- Correlate logs with `$ctx->requestId`; `RequestIdHeader` exposes it.
- `d()` / `dd()` are global helpers loaded explicitly from
  `src/Debug/functions.php`, inert without `APP_DEBUG`. Never leave a dump in
  committed code.
- See the package's `docs/debugging.md` and the Server-Timing recipe.

## Values, input and validation

The utility boundary is precise:

```text
Types narrows. Cast converts. Assert guarantees.
Lists returns zero-based lists. Arr transforms keyed arrays.
```

- `Kaly\Util\Types` narrows one decoded `mixed` field at a time
  (`stringOrNull()`, `nonEmptyStringOrNull()`, `listOrEmpty()`,
  `stringsOf()`, `arraysOf()`, `instancesOf()`). Domain semantics do not
  belong there.
- `Kaly\Util\Cast` converts loose input leniently and returns `null` on
  failure (`intOrNull()`, `boolOrNull()`...).
- `Kaly\Util\Assert` guarantees invariants and throws `Kaly\Ex` on failure,
  including when PHP assertions are disabled. It is not user-input validation.
- `Kaly\Util\Lists` transforms values into reindexed zero-based lists:
  `filter()`, `nonNull()`, `nonEmptyStrings()`, `instancesOf()`, `unique()`,
  `split()`. Keys are discarded, preserving value order.
- `Kaly\Util\Arr` works with meaningful keys: `mergeDistinct()`,
  `mapAssoc()`, `indexBy()` and `groupBy()`. Use `Arr` for keyed lookups and
  grouping, `Lists` for list transformations.

```php
Lists::filter($values, $predicate);
Lists::nonNull($values);
Lists::unique($values);

Arr::indexBy($records, $key);
Arr::groupBy($records, $key);
```

- `Kaly\Util\Env` reads deployment values with typed accessors
  (`getString`, `getInt`, `getBool`, `getList`...). `Env::parse()` validates
  a versioned `.env` in a test without touching the environment; the strict
  dotenv grammar has no interpolation or INI semantics.
- `Kaly\Util\Json` encodes and decodes with exceptions and typed shapes
  (`decodeMap`, `decodeList`); do not call `json_decode()` and check errors by
  hand.
- `Kaly\Util\Base64Url`, `Str` and `Fs` cover encoding, slugs and paths.
- `Kaly\Validation\Validator` collects violations into a `ValidationResult`;
  parsing input is not validating it. Read the input-and-forms reference for
  HTTP input mapping and validation.

## CLI arguments

`Kaly\Util\Args` is the small input contract for ordinary PHP scripts in `bin/`.
Call `Args::cli()` before loading the application bootstrap. Declare accepted
flags, value options and required positionals as simple arrays; use
`name => description` when usage should be self-documenting. Positionals are an
exact contract: declared names are required, extra values are rejected, and values
are readable by name or index.

`cli()` handles `--help`, short input errors and exit codes before application
boot. Use `Args::parse()` only for a custom boundary: it never prints or exits,
throws `ArgsInputException` for invalid input, and leaves output and status codes
to the script. `parse()` does not add `help` implicitly; declare and handle that
flag explicitly in a custom boundary. Require explicit confirmation flags such as
`--force` for destructive operations. Do not introduce a second argument parser
or a console framework for ordinary scripts.

## Time values

`Kaly\Util\Dates` strictly parses common date, time and RFC 3339 instant
representations into `DateTimeImmutable`. Use it at parsing boundaries when an
instant or native date object is the right representation.

Use Kaly's civil values when the application means a calendar or wall-clock
value independent of a timezone:

- `Kaly\Time\CivilDate`: one calendar day (`YYYY-MM-DD`);
- `Kaly\Time\CivilTimeOfDay`: a wall-clock time (`HH:MM:SS`, optional fraction);
- `Kaly\Time\CivilDateTime`: a civil date and time joined with `T`.

They are validated immutable values, compare as civil values, serialize to
their canonical representation, and are accepted directly by the default input
mapper. A civil value and an instant never convert implicitly: conversions name
the timezone explicitly. Use a real instant (`DateTimeImmutable`, often through
`ClockInterface`) for timestamps, expiration, ordering across timezones and
machine time. Use a richer temporal library only when the application needs
calendar operations beyond the primitive.

## HTTP responses

- Client failures are `Kaly\Http\Exception\*`: `NotFoundException`,
  `ForbiddenException`, `UnauthorizedException`, `TooManyRequestsException`
  (with `Retry-After`), `RedirectException`. Throw them rather than building
  error responses by hand. Extend `NotFoundException` or `ForbiddenException`
  for a domain-specific 404/403; extend `HttpException` directly for another
  status or body.
- Downloads go through `Kaly\Http\FileResponseFactory`.
- Rate limiting is not bundled: follow the rate limiting recipe.

## Tasks and logs

- Defer work through `Kaly\Task\TaskDispatcher`; `DirectTaskDispatcher` runs
  it in process. A queue is an application choice.
- `Kaly\Log\FileLogger` is a minimal PSR-3 logger; the application may bind
  any other.

## Tests

- `Kaly\Test\TestClient::for($app)` drives full in-process HTTP cycles, with
  cookies and explicit redirect following.
- Use `createRequest()` when the test must inspect or modify the initial PSR-7
  request before sending it:

```php
$request = $client->createRequest('POST', '/orders', ['json' => ['name' => 'Bike']]);
$request = $request->withHeader('X-Request-ID', 'test-request');
$response = $client->send($request);
```

  `send()` accepts any PSR-7 server request (`ServerRequestInterface`), stores
  response cookies like `request()`, and never follows redirects automatically.
  `request()` owns convenience construction and optional redirect following.
- `Kaly\Clock\FrozenClock`, `Kaly\Test\MemorySessionProvider` and
  `Kaly\Test\RecordingTaskDispatcher` replace time, sessions and tasks.
- Use the optional `kaly-tests` package for resource-aware validation suites;
  it is a development tool, not a requirement for ordinary application tests.
