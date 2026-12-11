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
a precise `string` return type; its docblock only documents the other action
result kinds available when the developer changes that type deliberately.

The command also registers `App\` in `autoload.psr-4`, adds the Composer
`serve` compatibility alias, describes it as `Start the PHP development server`
in Composer's `scripts-descriptions`, and runs `composer dump-autoload --no-scripts`.
The refresh is repeated even when no file changes, so rerunning the command
recovers a failed refresh; it can also be repaired manually before serving the
application. `init` expects Composer's default `vendor` directory.

`.env` carries safe defaults (`APP_DEBUG=false`) and is meant to be tracked.
`.env.local` enables debug mode locally and is added to `.gitignore`; it is a
development file and must not be deployed to production. `/data/` is ignored as
well because persistent application data is produced at runtime rather than
provided by the repository.

## Create a CLI script

```bash
vendor/bin/kaly make:script db:seed --description="Populate the database with demo content"
```

This creates `bin/db-seed.php`, registers `"db:seed": "@php bin/db-seed.php"` in
`composer.json`, and stores the description in Composer's native
`scripts-descriptions` object. `composer run --list` therefore exposes both the
command and its purpose without opening the implementation. This registration
is current scaffold compatibility behavior; direct `php bin/...` invocation is
the canonical execution path.

Script names use lowercase letters, digits and dashes in colon-separated
segments, and each segment starts with a letter. Colons become dashes in a flat
`bin/` directory: `db:seed` becomes
`bin/db-seed.php`. The scaffolder rejects empty segments, path traversal,
filesystem-hostile characters and collisions such as `db:seed` versus
`db-seed`. Composer event names, built-in command names and aliases already
used in `scripts-aliases` are rejected because they cannot execute the generated
script reliably. Existing unrelated Composer scripts and descriptions are
preserved; conflicting entries stop the operation. Like `init`, `make:script`
expects Composer's default `vendor` directory.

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
answers on `/blog`, with `IndexController::index()` as its index action.

Dash-separated module names follow the same namespace convention as Kaly:
`content-hub` becomes the `ContentHub` namespace.

## Safety rules

The scaffolder is deliberately small:

- it never overwrites a different existing file;
- it is idempotent when the expected file already exists;
- it refuses conflicting Composer autoload, script or script-description entries;
- it prints every file it creates or updates;
- `--dry-run` shows the operations without writing them;
- it does not generate empty `Domain`, `Application` or `Infrastructure`
  directories.

There is no runtime magic involved: generated files are ordinary application
code. Edit or delete them like any other file.
