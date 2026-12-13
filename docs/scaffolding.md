---
layout: default
title: Scaffolding
nav_order: 3
---
# Scaffolding

Kaly applications need no CLI at runtime. `vendor/bin/kaly` is only a
development tool: it writes ordinary application files that you then own, and
it never boots the application. Run `vendor/bin/kaly <command> --help` for the
exact options of `init`, `make:module` or `make:script`; help exits before any
file or Composer mutation.

## Initialize an application

Install Kaly with a PSR-7 implementation, then scaffold the application:

```bash
composer require lekoala/kaly nyholm/psr7
vendor/bin/kaly init
php -S 127.0.0.1:8000 -t public public/index.php
```

A successful `init` prints the same direct server command and the controller
file to edit for the home page, so the next action does not depend on rediscovering
this documentation.

`init` creates:

```text
bootstrap.php
public/index.php
modules/App/config.php
modules/App/src/Controller/IndexController.php
.env
.env.local
.gitignore
```

The `App` module is mounted on `/`, so the application answers immediately on
`http://127.0.0.1:8000`. `bootstrap.php` shares the application construction
between HTTP, future tests and CLI scripts. `public/index.php` is the only
public PHP entry point: PHP's built-in server also uses it as its router script
and registers the development static-file middleware there (see
[Serving](serving.md)). The generated index action returns a plain string with
a precise `string` return type. A few short comments state the only non-obvious
conventions: how `/` reaches the method, the difference between constructor
dependencies, route parameters and a trailing `RequestInput` parameter, and where the
installed first-feature guide lives.

The command also registers `App\` in `autoload.psr-4` and runs
`composer dump-autoload --no-scripts`. The refresh is repeated even when no file
changes, so rerunning the command recovers a failed refresh; it can also be
repaired manually before serving the application. `init` expects Composer's
default `vendor` directory. It does not create a Composer `serve` script: use
the direct PHP server command shown above. Existing applications keep any
previously generated Composer scripts because those files belong to them.

`.env` carries safe defaults (`APP_DEBUG=false`) and is meant to be tracked.
`.env.local` enables debug mode locally and is added to `.gitignore`; it is a
development file and must not be deployed to production. `/data/` is ignored as
well because persistent application data is produced at runtime rather than
provided by the repository.

## Create a CLI script

```bash
vendor/bin/kaly make:script db:seed --description="Populate the database with demo content"
```

This creates `bin/db-seed.php` without modifying `composer.json`. The generated
file carries its own description and `--help` output through `Args::cli()`;
direct `php bin/...` invocation is the execution path. A successful generation
prints the editable file and the exact help and run commands using the generated
filename.

Script names use lowercase letters, digits and dashes in colon-separated
segments, and each segment starts with a letter. Colons become dashes in a flat
`bin/` directory: `db:seed` becomes
`bin/db-seed.php`. The scaffolder rejects empty segments, path traversal and
filesystem-hostile characters. It does not track script identity: when names
such as `db:seed` and `db-seed` target the same file, identical generated
content is simply idempotent while different content is refused like any other
file conflict. Composer command names and script metadata are irrelevant to the
generated file and are not inspected. Composer's vendor layout remains relevant
only because the generated file requires `vendor/autoload.php` before parsing
arguments: like `init`, `make:script` refuses a custom `vendor-dir` rather than
generating a script that cannot start.

The generated script calls `Args::cli()` before loading `bootstrap.php`, so help
and input errors are handled before the application is constructed and booted.
It is an ordinary editable PHP file. Because `bin/` scripts are not
Composer-autoloaded classes, scaffolding a script does not run
`composer dump-autoload`. See [Console scripts](recipes/console.md) for execution,
argument declarations and help output.

## Create a module

```bash
vendor/bin/kaly make:module Blog
```

This creates:

```text
modules/Blog/config.php
modules/Blog/src/Controller/IndexController.php
```

and registers `Blog\` in `autoload.psr-4` before refreshing the Composer
autoloader. No mount or route declaration is needed: by convention, the module
answers on `/blog`, with `IndexController::index()` as its index action. The
command output names the generated controller and this conventional URL.
Continue with [Your first feature](first-feature.md) to turn the scaffold into
a typed, validated and tested feature.

Dash-separated module names follow the same namespace convention as Kaly:
`content-hub` becomes the `ContentHub` namespace.

## Optional Bun command runner

Direct PHP and `vendor/bin` invocations remain the canonical execution path. An
application that already uses Bun may expose the same commands as local,
runner-independent recipes without making Bun a PHP requirement:

```json
{
    "private": true,
    "scripts": {
        "serve": "php -S 127.0.0.1:8000 -t public public/index.php",
        "test:php": "php vendor/bin/kaly-tests",
        "lint": "php vendor/bin/mago lint",
        "analyze": "php vendor/bin/mago analyze",
        "format": "php vendor/bin/mago fmt",
        "check": "bun run lint && bun run analyze",
        "ci": "bun run check && bun run test:php"
    }
}
```

```toml
# bunfig.toml
env = false

[run]
shell = "bun"
```

Use Bun 1.4 or newer for this configuration: `env = false` disables Bun's
automatic `.env` loading, leaving environment ownership to PHP and Kaly. The
Bun shell is already the default on Windows; setting it explicitly keeps Linux,
macOS, WSL and Windows closer together. Prefer `bun run test:php` or
`bun run ci` over native-looking shortcuts such as `bun test`: explicit
`bun run` avoids collisions with current or future Bun commands. No
`bun install` is needed when `package.json` has no JavaScript dependencies.

This is an application-level convenience, not a scaffolded requirement. The
scaffolder does not generate these files yet; the convention is being validated
through real application usage before any generation decision.

## Safety rules

The scaffolder is deliberately small:

- it never overwrites a different existing file;
- its idempotence is limited to the same scaffolder version: intact files
  generated by older versions are application files and may be refused as
  conflicts rather than migrated;
- it refuses conflicting Composer autoload mappings;
- it prints every file it creates or updates;
- `--dry-run` shows the operations without writing them;
- it does not generate empty `Domain`, `Application` or `Infrastructure`
  directories.

There is no runtime magic involved: generated files are ordinary application
code. Edit or delete them like any other file.
