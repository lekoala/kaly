<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/assets/brand/kaly-logo-dark.svg">
  <img src="docs/assets/brand/kaly-logo-light.svg" alt="Kaly" width="480">
</picture>

# Kaly PHP framework

[![Latest Version](https://img.shields.io/packagist/v/lekoala/kaly)](https://packagist.org/packages/lekoala/kaly) [![Total Downloads](https://img.shields.io/packagist/dt/lekoala/kaly)](https://packagist.org/packages/lekoala/kaly) [![License](https://img.shields.io/packagist/l/lekoala/kaly)](https://packagist.org/packages/lekoala/kaly) [![PHP Version Require](https://img.shields.io/packagist/php-v/lekoala/kaly)](https://packagist.org/packages/lekoala/kaly)

> A small modular PSR HTTP framework with convention-based routing, first-class dependency injection and a composable ecosystem

Kaly is an opinionated but lightweight application framework built on PHP standards:

- **PSR based:** PSR-7 messages, PSR-11 container, PSR-15 middleware.
- **Dependency injection:** powered by [kaly-di](https://github.com/lekoala/kaly-di),
  autowiring and explicit definitions.
- **Hierarchical routing:** every url belongs to one module, resolved by
  convention-based controller/action URLs, an explicit route table or a custom
  resolver. `config.php` can hold small routing declarations, while an optional
  `routes.php` can own all module routing; conventional URLs need no declaration.
- **Typed request input and validation:** map HTTP input to typed PHP objects,
  with explicit validation and structured violations.
- **Modular architecture:** each module has its own config, controllers,
  templates and assets.
- **Middleware support:** plain PSR-15 middleware, applied in bands
  (incoming, routed, outgoing).
- **Internationalization:** request-locale resolution, translation contracts,
  typed translation values and localized rendering.
- **User feedback:** semantic, translatable messages for ordinary responses,
  AJAX fragments and session-backed flash messages.
- **Renderer agnostic:** [kaly-tpl](https://github.com/lekoala/kaly-tpl) is the
  zero-configuration default once installed (lightweight native PHP); Latte and
  Twig stay supported through tiny adapters.
- **Optional forms:** [kaly-forms](https://github.com/lekoala/kaly-forms)
  provides server-rendered forms without coupling form rendering to request
  handling or validation.
- **Persistence agnostic:** bring your own database, ORM or repository
  implementation. Kaly does not impose a persistence layer.
- **Auth and browser security bundled:** request identity with permissions,
  session login, CSRF, CSP nonces and method override (see
  [docs/auth.md](docs/auth.md) and [docs/security.md](docs/security.md)).
- **Rate limiting:** compose a PSR-15 middleware with a shared limiter;
  [Symfony RateLimiter](https://symfony.com/doc/current/rate_limiter.html) is
  recommended (see the [rate limiting recipe](docs/recipes/rate-limiting.md)).
- **HTTP-client agnostic:** outgoing calls go through any PSR-18 client, such as
  Buzz or Symfony HttpClient (see the [HTTP client recipe](docs/recipes/http-client.md)).

## Stability

Kaly is `0.x`: **breaking changes are made deliberately**, in favor of a smaller
and sharper public API rather than piled up behind aliases and deprecation
layers. Read [UPGRADE.md](UPGRADE.md) before upgrading: it lists every removal
and rename, with the migration.

Internal `lekoala/kaly-di` and `lekoala/kaly-tpl` are `0.x` too and may evolve
independently.

`UPGRADE.md` is the record of what changed and why. There is no promise of
backward compatibility within `0.x`.

## Views

Kaly stays renderer agnostic, while `lekoala/kaly-tpl` becomes the default once
installed: return a `Kaly\View\View` from a controller without registering a
renderer. Latte and Twig remain supported through explicit `Kaly\View\RendererInterface`
bindings (see [docs/views.md](docs/views.md)).

## Requirements

- PHP 8.4+ (PHP 8.6 is the reference runtime)
- A PSR-7 implementation for your application (Nyholm is recommended); the core only
  depends on the PSR interfaces.

## Installation

```bash
composer require lekoala/kaly nyholm/psr7
vendor/bin/kaly init
php -S 127.0.0.1:8000 -t public public/index.php
```

`kaly init` scaffolds a minimal application with a root module, the local
development server files and the recommended environment conventions. New
modules can be scaffolded later with `vendor/bin/kaly make:module Blog`; they
answer by convention under `/blog`. See [docs/scaffolding.md](docs/scaffolding.md),
then build [your first feature](docs/first-feature.md): a typed controller,
validated input, injected context and first HTTP test.

## Reference application

[`kaly-demo-app`](https://github.com/lekoala/kaly-demo-app) is the reference
application for Kaly: two modules, PostgreSQL, Doctrine DBAL and Migrations,
`kaly-tasks`, `kaly-tpl`, `kaly-tests`, `kaly-mago`, and an opt-in Buggregator
development scenario. It consumes published Kaly packages and is the place to
see the composition, testing and static-analysis conventions in practice.

It is an application repository, not a Composer package: it is not published on
Packagist and is meant to be cloned and run.

## Ecosystem

Kaly keeps its HTTP core small and complements it with focused, independently
versioned packages. Use only the building blocks your application needs.

### Foundations

| Package | Purpose |
| --- | --- |
| [kaly-di](https://github.com/lekoala/kaly-di) | Lightweight dependency injection with autowiring and explicit definitions. |
| [kaly-contracts](https://github.com/lekoala/kaly-contracts) | Shared interoperability contracts between packages. |

### Optional building blocks

| Package | Purpose |
| --- | --- |
| [kaly-tpl](https://github.com/lekoala/kaly-tpl) | Lightweight native PHP template engine. |
| [kaly-forms](https://github.com/lekoala/kaly-forms) | Server-rendered HTML forms with reusable fields and presentation profiles. |
| [kaly-tasks](https://github.com/lekoala/kaly-tasks) | Background tasks, queues and workers. |

### Development tools

| Package | Purpose |
| --- | --- |
| [kaly-tests](https://github.com/lekoala/kaly-tests) | Lightweight testing, resource-aware execution and validation evidence. |
| [kaly-mago](https://github.com/lekoala/kaly-mago) | Static analysis of Kaly dependency injection definitions. |

Kaly does not require a particular database, ORM, template engine, form library,
queue backend or test runner. Its packages compose through small explicit
contracts rather than a mandatory application stack.

See the [integration recipes](docs/recipes/) for examples of composing these
packages with Kaly and third-party libraries.

## Agent skill for applications

Kaly ships the [`kaly` skill](skills/kaly/SKILL.md) and its references in
`vendor/lekoala/kaly/skills/kaly/`. It guides agents working on applications
that consume Kaly. The bundle is included in Composer packages; installation
does not change the application's agent configuration.

For Codex, copy the entire folder into the application's `.agents/skills/`
directory, a [supported local skill location](https://learn.chatgpt.com/docs/build-skills#where-codex-loads-local-skills).
Run from the application root on macOS/Linux:

```bash
mkdir -p .agents/skills
cp -R vendor/lekoala/kaly/skills/kaly .agents/skills/
```

Or in PowerShell:

```powershell
New-Item -ItemType Directory -Force .agents/skills | Out-Null
Copy-Item -Recurse vendor/lekoala/kaly/skills/kaly .agents/skills/
```

Invoke it explicitly with `$kaly`, or let Codex select it for relevant tasks.
For other agents, expose the same folder using their skill installation mechanism.
Refresh the copied bundle after upgrading Kaly, including its `references/` folder.

## Quick start

For a guided progression from the scaffold to the first test, start with
[your first feature](docs/first-feature.md).

```php
// public/index.php
require __DIR__ . '/../vendor/autoload.php';

Kaly\Core\App::create(dirname(__DIR__))->run();
```

```php
// modules/app/config.php  ->  the module exists because of this file,
//                             and it owns the root because it mounts '/'
use Kaly\Core\ModuleConfig;

return static function (ModuleConfig $module): void {
    $module->mount('/');
};
```

```php
// modules/app/src/Controller/IndexController.php  ->  GET /
namespace App\Controller;

final class IndexController
{
    public function index(): string
    {
        return 'Hello';
    }
}
```

A module is any folder of `modules/` with a `config.php` (it may be empty):
without it the folder is invisible and its urls 404. Any other
module is routable under its name (`modules/Shop` answers on `/shop/...`).
The controller above needs no route declaration: its public `index()` action is
the conventional root action. Declare explicit routes in `config.php`, or in an
optional `routes.php` when the routing declarations deserve their own file.
See [UPGRADE.md](UPGRADE.md) when updating.

## Documentation

- Online: [https://lekoala.github.io/kaly/](https://lekoala.github.io/kaly/)
- Raw Markdown in [`docs/`](docs/) stays readable directly on GitHub
- [Check dependency injection bindings with Mago](docs/di.md#check-bindings-with-mago)
- Local preview: `bundle exec --gemfile=docs/Gemfile jekyll serve --source docs --livereload` (requires Ruby + Bundler)

## Testing

Development tools are invoked directly rather than through a required task
runner (see [the design note](docs/design/runner-independent-development-commands.md)):

```bash
php -d zend.assertions=1 vendor/bin/phpunit
```
