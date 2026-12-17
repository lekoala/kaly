---
layout: default
title: DI
nav_order: 1
---
# DI

> A strict PSR-11 container

The dependency injection is provided by the standalone
[`lekoala/kaly-di`](https://github.com/lekoala/kaly-di) package.

## Introduction

The component is split in three small pieces:

- `Definitions` — declares the object graph (bindings, factories, constructor parameters, callbacks);
- `Injector` — creates fresh objects and calls methods, resolving object dependencies through PSR-11;
- `Container` — a PSR-11 container that resolves and caches services.

In Kaly, these declarations belong in the owning module's
[`config.php`](modules.md#configphp). `Definitions` expresses the composition
directly; it does not load a separate application configuration tree. The container
then builds the declared objects on demand. Controllers and services receive their
dependencies through constructors; container lookups belong at the composition boundary.

## Usage

The container only exposes `has` and `get` (PSR-11). The basic usage is:

```php
use Kaly\Di\Container;
use Kaly\Di\Definitions;

$definitions = new Definitions();
$definitions->bind(UserRepositoryInterface::class, UserRepository::class);

$container = new Container($definitions);

$container->has(UserRepositoryInterface::class);
$container->get(UserRepositoryInterface::class);
```

Any dependency of a resolved class is injected automatically from the container.

## Registration assertions

With `zend.assertions=1`, kaly-di checks service identifiers, concrete classes
and binding compatibility during registration. These checks can autoload
classes even when the request never uses the services.

```php
$app = App::create(__DIR__)->debug()->eagerAssertions(false)->boot();
```

Set this before boot. It applies to each module's definitions and the merged
builder used by `whenAllLoaded()`, framework defaults and `App::configure()`.
Duplicate registrations and merge conflicts still fail during composition.
A missing implementation can now fail on first resolution, or go unnoticed
if the service is never requested. The default is `true` and respects PHP's
`zend.assertions` setting. Debug mode and profiling are independent.

## Definitions

`Definitions` is `final`. The main methods are:

- `instance(string $id, object $instance)` — register an already constructed object;
- `factory(string $id, Closure $factory)` — construct the service lazily through a closure;
- `bind(string $abstract, string $concrete)` — map an id to the concrete class
  constructed for it (note the **abstract → concrete** order), with optional
  named constructor arguments;
- `alias(string $alias, string $target)` — make an id resolve to another entry
  (same shared instance, no second callback run);
- `rebind(string $id, string|object $implementation)` — intentionally replace an
  existing definition while keeping its parameters and callbacks;
- `remove(string $id)` — remove a definition or alias before a clean re-registration;
- `parameter(string $id, string $name, mixed $value)` — supply one constructor argument;
- `parameters(string $id, mixed ...$params)` — supply constructor arguments by name;
- `defaults(string $id, mixed ...$params)` — complete missing constructor arguments
  without replacing existing values;
- `callback(string $id, Closure $fn, ?string $name = null)` — run a closure once
  the service is instantiated, with an optional name;
- `merge(Definitions $other)`, `has(string $id)`, `serviceIds()`.

Merging is strict and atomic: a duplicated service id, alias, parameter key,
named callback or convention source is a conflict, even with the same value. A
failed merge leaves the object unchanged and reports every conflict. During
application boot, Kaly also names the modules responsible for conflicting
services, parameters and callbacks.

```php
$definitions
    ->bind(MailerInterface::class, SmtpMailer::class)
    ->callback(Translator::class, static function (Translator $translator): void {
        $translator->setDefaultLocale('fr');
    });
```

Factories run when their service is first requested and receive the container.
Use it to resolve object dependencies when construction needs a factory:

```php
use Psr\Container\ContainerInterface;

$definitions->factory(ReportExporter::class, static function (ContainerInterface $container): ReportExporter {
    return new ReportExporter($container->get(ReportRepository::class), format: 'csv');
});
```

A factory must return the service object. A closure that needs no dependencies
may omit the container argument. Services resolved through the same id are shared;
lazy construction does not mean a new instance on every request, nor does it delay
the construction of a dependency once its consumer needs it.

There is no definitions lock. A `Container` snapshots the supplied definitions
when it is constructed, so later edits to the builder do not mutate the running
container. Kaly creates that snapshot once during boot.

`rebind()` keeps the constructor parameters and callbacks registered under the
service id. A class-string creates an independent construction, while an object
is the replacement instance; a closure is therefore the service object itself,
not a factory. Use `remove()` followed by `factory()` to replace a definition
with a factory, or before a clean re-registration that must drop parameters and
callbacks.

## Constructor values

The container resolves objects, not scalar configuration entries. `instance()`
requires an object and `bind()` requires a class name. Supply scalars with
`bind()`, `parameter()` or `parameters()`, or pass them directly in a factory.

For example, an application's `SearchClient` implements `SearchInterface` and takes
`string $url` and `string $apiKey` constructor arguments:

```php
use Kaly\Util\Env;

$di->bind(SearchInterface::class, SearchClient::class, [
    'url' => Env::getString('SEARCH_URL'),
    'apiKey' => Env::getString('SEARCH_API_KEY'),
]);
```

Object dependencies are still autowired. The array configures
`SearchInterface::class`, so its values take precedence over any defaults
configured for `SearchClient::class`. Use `parameters()` on a concrete class to
configure it for autowiring. Parameter names must match the constructor.
These parameters configure container construction;
`Injector::make()` does not read them.

Here `Env` is read during registration. To read a value only when the service is
built, supply a parameter closure, for example:

```php
$di->parameter(SearchInterface::class, 'url', static fn() => Env::getString('SEARCH_URL'));
```

A parameter closure receives the container and returns the argument value. Choose
the timing deliberately: values captured during boot stay fixed, while a lazy read
uses the environment at first resolution. Neither approach provides per-request
configuration for a shared service. For `.env` loading and precedence, see
[App](app.md#env-variables).

Keep these reads in the composition root. Introduce a policy or options object only
when it is a meaningful dependency, as described in
[Modules](modules.md#values-and-configuration-objects).

## Check bindings with Mago

[kaly-mago](https://github.com/lekoala/kaly-mago) is an optional development
extension for Mago. Its `kaly/di` plugin checks explicit `bind()` calls when
both class references can be resolved statically. It reports incompatible
implementations, unknown constructor parameter names and clearly incompatible
scalar values. It checks the arguments on each `bind()` call, even when a later
`parameters()` call would replace a value at runtime.

The extension follows Mago 1.66 and the kaly-di API with constructor arguments
in the third position of `bind()`. Install it as a development dependency:

```bash
composer require --dev lekoala/kaly-mago:^0.4
```

Create `.mago/worker.php` with the application's Composer autoloader.

```php
<?php

require dirname(__DIR__) . '/vendor/autoload.php';

(new Mago\Sdk\Worker(Kaly\Mago\KalyExtension::create()))->run();
```

Register the worker in `mago.toml`.

```toml
[extension-hosts.kaly]
command = ["php", ".mago/worker.php"]
```

Include the directories that declare bindings, such as `modules/`, in
`[source].paths` and run `vendor/bin/mago analyze`.

## Stateful services and request lifetime

Shared services must be re-entrant: in a worker the container outlives the
request, so a service kept between cycles must never carry request state. Keep
request state in `HttpContext`, action locals, or a value passed along — never
in a shared singleton.

A stateful resource (an entity manager, a unit of work, a transaction) belongs
to the operation, not to the request. Inject a shared factory and open a fresh
resource per operation:

```php
$entityManagerFactory->with(function (EntityManager $em) use ($order): void {
    $em->transactional(static function () use ($em, $order): void {
        // ...
    });
});
```

After a failed transaction, throw the resource away and open a clean one —
even inside the same request. The owner opens, the owner closes: Kaly never
flushes or closes resources automatically at the end of a response.

Do not register a transient factory with `Definitions::factory()` and expect a new
instance per resolution: factories are shared and their result is cached.
There is deliberately no request-scope container: until a second real use case
proves that one instance per HTTP cycle is needed, the per-operation factory
above is the whole pattern.

## Injector

`Injector::make()` creates a class and `Injector::invoke()` calls a callable,
resolving the arguments from the container:

```php
$injector = new Injector($container);

$controller = $injector->make(MyController::class, request: $request);
$result = $injector->invoke([$controller, 'myAction'], ...$params);
```

`make()` creates a fresh instance of the concrete class, independently of its
container definition. It resolves object dependencies through the container, but
scalar arguments must be supplied explicitly, have a default, or be nullable.
Use `Container::get()` when you want the configured, shared service.

## Strict definitions

The container is permissive by default: it can instantiate any existing class. Bind an
interface to be able to resolve it — `has()` only returns `true` for an interface once
it has been defined.

Strictness applies to configuration mistakes, not to autowiring:

- defining the same id twice, merging two definitions that own the same id, or
  rebinding an unknown id throws a `DefinitionException` (unconditional, it also
  implements PSR-11 `ContainerExceptionInterface`);
- parameters configured for a constructor that does not declare them are rejected
  when the service is resolved — a typo'd parameter name fails fast instead of
  being ignored;
- `Injector::make()` / `Injector::invoke()` validate the argument list first:
  unknown named arguments, the same parameter given twice, surplus positionals
  and positional-after-named throw an `InvalidArgumentException`. Only pass what
  the constructor declares;
- a union parameter with several available candidates (`Foo|Bar`) is ambiguous
  and fails with an `UnresolvableParameterException`: pass the dependency
  explicitly.

## Exceptions

The component throws PSR-11 exceptions (`NotFoundExceptionInterface`,
`ContainerExceptionInterface`) as well as a `CircularReferenceException`.

