---
layout: default
title: Testing
nav_order: 16
---
# Testing

`Kaly\Test\TestClient` drives the application in memory: PSR-7 request in,
PSR-7 response out. No socket, no server, no browser state.

```php
use Kaly\Test\TestClient;

$app = App::create(__DIR__)->boot();
$client = TestClient::for($app);

$client->get('/hello')
    ->assertStatus(200)
    ->assertHeader('Content-Type', 'application/json')
    ->assertJson(['hello' => 'world']);
```

`TestClient::for()` needs the container, so the app must be booted.

The whole `Kaly\Test` namespace is test tooling. It is declared `TestOnly` for
applications that enable kaly-mago architectural analysis; production services
must not type against or instantiate it. See [Architecture that is actually
enforced](architecture-enforcement.md).

Booting installs a process-wide error handler that converts PHP errors to
exceptions. Call `$app->shutdown()` in `tearDown()` to restore the previous
handler and error settings: PHPUnit reports a test that leaves a handler
behind as risky.

```php
protected function tearDown(): void
{
    $this->app->shutdown();
}
```

Use `App::default()` when the test targets the behavior of a recommended Kaly
application; use `App::create()` with an explicit `routing()` configuration
when the routing convention itself is a precondition of the test.

`request()` is the primitive, the verbs are sugar over it:

```php
$client->request('POST', '/orders', ['json' => [...]]);
$client->get('/search', ['query' => ['q' => 'kaly']]);
$client->post('/login', ['form' => ['user' => 'ada']]);
```

The `$options` vocabulary is closed: `headers`, `query`, `form`, `files`, `json`, a raw
`body`, explicit `cookies`, and `maxRedirects` for automatic redirect
following — a single body kind per request. Anything else fails loudly instead
of being silently ignored.

For tests that repeatedly boot a subset of services, use
`App::default(__DIR__)->eagerAssertions(false)->boot()` to avoid autoloading
unused implementations during [DI checks](di.md#registration-assertions).
PHP assertions in application code stay active with `zend.assertions=1`.
Keep a boot test with the default checks enabled to catch broken bindings.

## Building a request before sending it

`createRequest()` returns the initial PSR-7 request without sending it. This is
the request the client built: URI, query parameters, headers, cookies, parsed
body and uploads. `send()` accepts any PSR-7 request and returns the response.

```php
$request = $client->createRequest('POST', '/orders', ['json' => ['name' => 'Bike']]);
$request = $request->withHeader('X-Request-Id', 'req-1');
$response = $client->send($request);
```

A query string already present in the URI reaches `getQueryParams()`, exactly
like a server would expose it, and the URI keeps its original bytes. The `query`
option merges over it and rebuilds the query string only then. `send()` does
not follow redirects: `request()` owns that policy, and `followRedirect()` still
works on the last response.

The request returned by `createRequest()` is the **initial** one. Middlewares may
replace it with another instance; a routed probe is the way to observe that
transformed request. The client does not mutate the initial object.

`send()` stores the response cookies like `request()`, but it does not merge the
client cookie store silently: a caller-built request carries the cookies it
already has.

For uploads, pass PSR-7 `UploadedFileInterface` objects in `files`, optionally
alongside `form`:

```php
$client->post('/admin/media', [
    'form' => ['title' => 'Photo'],
    'files' => ['image' => $uploadedFile, 'gallery' => [$firstFile, $secondFile]],
]);
```

Nested arrays and upload errors are preserved. The client sets the parsed body
and uploaded files directly on the server request; it does not encode a multipart
body. It sends `Content-Type: multipart/form-data` unless `headers` gives one, so
middlewares that read form fields, such as method override, see a form submission.
`files` cannot be combined with `json`
or a raw `body`. Construct the uploaded objects using your PSR-7 implementation.

`TestResponse` offers `assertStatus()`, `assertHeader()`, `assertLocation()`,
`assertBody()` and `assertJson()`: plain PHPUnit assertions, so failures are real
PHPUnit errors with the usual diffs. These methods are a PHPUnit facade and
require `phpunit/phpunit` in the consuming project's development dependencies.

`response` is the framework-independent boundary: it goes back to plain
PSR-7. `TestClient`, its request simulation, cookie store, redirect handling
and the `TestResponse::$response` property do not require PHPUnit. Another test
engine can therefore consume the response directly - here one exposing an
`expect()` API:

```php
$response = $client->get('/')->response;

expect($response->getStatusCode())->toBe(200);
```

Kaly does not provide an assertion-engine abstraction. PSR-7 is the shared
contract; each test engine owns its assertions.

## Stateful flows: cookies and redirects

The client keeps the response cookies sufficient for application and session
testing — not a full HTTP cookie jar (RFC 6265): names and values persist,
attributes (domain, path, secure, expiry) are neither enforced nor stored.
Explicit `cookies` win over the stored ones; `clearCookies()` resets the store
and the read-only `cookies` property inspects it.

Cookie values in the store, the `cookies` option and the request's cookie
parameters are decoded strings. The client URL-encodes values when building
the `Cookie` header. An explicit `Cookie` header is sent unchanged, regardless
of header name casing; it is not parsed into cookie parameters. Those still
come from the store and the `cookies` option. On redirect, the client rebuilds
the header from the updated store instead of replaying the previous header.

```php
$client->post('/login', ['form' => ['user' => 'ada']])->assertStatus(303);
$client->followRedirect()->assertBody('user:42');

// Or in one go, with a bounded automatic following:
$client->post('/login', ['form' => ['user' => 'ada'], 'maxRedirects' => 5])
    ->assertBody('user:42');
```

303 (and 301/302 on POST) become GET; 307/308 replay the method, the body and
the parsed body and uploaded file objects
(streams cannot be replayed and fail loudly). Query-only and relative
locations resolve against the last request — keeping its origin, so a later
absolute same-origin redirect is not mistaken for cross-origin; cross-origin
locations are
refused, and loops past the limit fail instead of hanging.
When a redirect changes the request to GET, form data and files are discarded.
Replayed uploads reuse the same objects, so files already moved by the application
are not recreated.

Sessions across requests need a provider that outlives the cycle:
`Kaly\Test\MemorySessionProvider` keeps the data while the client jar carries
the id. Bind it explicitly before booting the tested app —
`ArraySessionProvider` stays for isolated cycles and never persists silently:

```php
$app = App::create(__DIR__)
    ->configure(static function (Definitions $di): void {
        $di->rebind(SessionProviderInterface::class, new MemorySessionProvider());
    })
    ->boot();
```

## Password fixtures

Use the same injected `Kaly\Auth\PasswordHasher` for fixtures, seeders and
login code, with a cheap bcrypt policy in the test composition:

```php
use Kaly\Auth\PasswordHasher;
use Kaly\Core\App;
use Kaly\Di\Definitions;

$app = App::create(__DIR__)
    ->configure(static function (Definitions $di): void {
        $di->instance(PasswordHasher::class, new PasswordHasher(PASSWORD_BCRYPT, ['cost' => 4]));
    })
    ->boot();

$passwords = $app->container()->get(PasswordHasher::class);
$initializer->seedAdministrator(
    email: 'admin@example.test',
    passwordHash: $passwords->hash('secret'),
);
```

`instance()` declares the policy when it was previously only autowired. If the
application already declares a production policy in module configuration or
an earlier configure hook, replace that declaration with `rebind()` instead:

```php
$di->rebind(PasswordHasher::class, new PasswordHasher(PASSWORD_BCRYPT, ['cost' => 4]));
```

Avoid production-cost `password_hash()` calls in test setup. Bcrypt cost 4
produces ordinary salted hashes compatible with `password_verify()`; each call
gets a fresh salt. Fixture setup and login must resolve the same configured
dependency. Tests of the application's hashing policy should exercise its
actual production configuration. No environment-dependent cost or hash cache
is needed.

For tests that only need an authenticated identity, an application helper can
call `SessionAuthentication::login()` with its user and permissions. Keep tests
of the login form and credential validation on the real login flow. Kaly leaves
the user lookup in that helper to the application. See [Auth](auth.md).

## Mutation testing with Infection

If you want to test the quality of your PHPUnit suite, not just that it passes,
run mutation testing with [Infection](https://infection.github.io/guide/): it will
mutate the code under test and verify whether your tests catch the change.

```bash
composer install
php -d zend.assertions=1 vendor/bin/infection --threads=max
```

The project ships with a default configuration in `infection.json5`, so a run
uses the repository's PHPUnit setup and the Kaly source tree directly. Run
these commands with the PHP version used
by the test suite and a working coverage driver (Xdebug with coverage enabled,
PCOV, or phpdbg). With Xdebug, set `XDEBUG_MODE=coverage` in your shell if needed.
Infection generates coverage automatically and runs the initial suite in random
order; the tests must pass without warnings before mutations can run.

To reuse coverage generated separately, provide PHPUnit XML coverage and JUnit
reports (the Clover report from the coverage command is not sufficient):

```bash
php -d zend.assertions=1 vendor/bin/phpunit --coverage-xml=var/coverage/coverage-xml --log-junit=var/coverage/junit.xml
php -d zend.assertions=1 vendor/bin/infection --threads=max --coverage=var/coverage
```

This is especially useful for the router, auth and input code where a single
missed branch often hides a real regression.

## Slow tests

In-process tests with `TestClient` should stay in the millisecond range. To
spot the ones that drift (a production hashing cost, a real network call, a
sleep), add the slow test detector:

```bash
composer require --dev ergebnis/phpunit-slow-test-detector
```

and register its extension in `phpunit.xml.dist`:

```xml
<extensions>
    <bootstrap class="Ergebnis\PHPUnit\SlowTestDetector\Extension"/>
</extensions>
```

PHPUnit then lists the slowest tests above a threshold (500 ms by default)
after each run.

## Testing boundaries

Two rules draw the boundary:

- `Kaly\Test` is provided by Kaly but is **not part of the production runtime**:
  PHPUnit only backs the fluent `TestResponse` facade, request simulation never
  requires it, and no assertion machinery of ours mirrors a test engine.
- `TestClient` is an **in-process HTTP client, not a browser emulator**: no
  history, no DOM. What would need a browser stays out.
