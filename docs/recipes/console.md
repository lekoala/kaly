---
layout: default
title: Console scripts
nav_order: 1
---
# Console scripts

Use a CLI script for synchronous, application-owned operations such as
migrations, imports, seeders and data repair. Use a Kaly task for a dispatchable
unit of work handled through the task abstractions or a queue.

Kaly does not provide a console framework. A command is an ordinary PHP file in
`bin/`; Composer makes it discoverable and executable, `Kaly\Util\Args` parses
arguments, and the file owns its application logic.

## Generate a script

```bash
vendor/bin/kaly make:script db:seed --description="Populate the database with demo content"
```

This creates `bin/db-seed.php` and registers both Composer entries:

```json
{
    "scripts": {
        "db:seed": "@php bin/db-seed.php"
    },
    "scripts-descriptions": {
        "db:seed": "Populate the database with demo content"
    }
}
```

`composer run --list` then exposes the script and its purpose. Unrelated Composer
scripts and descriptions are preserved. If the same name already has a different
command or description, scaffolding stops instead of overwriting it.

Colon-separated names create flat, predictable files: `db:seed` becomes
`bin/db-seed.php`. No autoload refresh is needed for a PHP file in `bin/`, so
`make:script` never runs `composer dump-autoload`.

Run the script either directly or through Composer:

```bash
php bin/db-seed.php
composer db:seed
composer db:seed -- --force
```

Everything after Composer's `--` separator is forwarded to the script. Direct
execution remains useful in deployment and debugging contexts where Composer is
not invoked.

`kaly init` also registers `composer serve`, described as “Start the PHP
development server”. It runs `@php -S 127.0.0.1:8000 -t public public/index.php`;
see [Serving](../serving.md).

## Generated script shape

The generated file is deliberately small and editable. It declares its
arguments, handles `--help`, and only then requires the application bootstrap:

```php
<?php

declare(strict_types=1);

use Kaly\Ex;
use Kaly\Util\Args;

require_once dirname(__DIR__) . '/vendor/autoload.php';

try {
    $args = Args::parse(
        $argv,
        flags: ['help'],
        values: [],
        positionals: [],
        description: 'Populate the database with demo content',
    );
} catch (Ex $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(2);
}

if ($args->flag('help')) {
    echo $args->usage();
    exit(0);
}

/** @var \Kaly\Core\App $app */
$app = require dirname(__DIR__) . '/bootstrap.php';
$app->boot();

// Your script goes here.
```

Help is therefore available before construction and boot. It still works when
configuration, database access or another infrastructure dependency is broken.
The bootstrap PHPDoc annotation is fully qualified so static analysis and IDEs
know the exact application type.

The command never boots the application during generation. The generated file is
not a plugin or framework-managed command class: edit it like any other
application file.

## Declare arguments and generate help

`Args::parse()` accepts simple arrays. Use a list for a declaration without a
description, or `name => description` for self-documenting declarations:

```php
$args = Args::parse(
    $argv,
    flags: [
        'help' => 'Show this help',
        'force' => 'Required because existing records are deleted',
    ],
    values: [
        'format' => 'Output format',
    ],
    positionals: [
        'archive' => 'Archive to import',
    ],
    description: 'Reset and import an archive',
);

if ($args->flag('help')) {
    fwrite(STDOUT, $args->usage());
    exit(0);
}
```

The generated usage is derived from the same declarations used for parsing, so
the help cannot drift from the accepted flags and options:

```text
Reset and import an archive

Usage:
  bin/import.php [--help] [--force] [--format <format>] <archive>

Options:
  --help             Show this help
  --force            Required because existing records are deleted
  --format <format>  Output format

Arguments:
  archive  Archive to import
```

Positional names are descriptive documentation. They are not enforced as a
fixed positional schema; values are still read by index with `positional()`.
This keeps the parser small and preserves the existing parsing behavior.

`--help` is never implicit: declare it in `flags` when the script handles it.
A plain `'help'` entry receives the standard “Show this help” description,
while `'help' => '...'` customizes it. Descriptions never change parsing
behavior, so adding documentation to an existing script cannot make an
unhandled `--help` flag fall through to destructive application logic.

`Args` never prints, exits or terminates the process. It throws `Kaly\Ex` for
unknown arguments, missing option values and invalid declarations. The script
decides how to present errors and which status code to return.

## Destructive operations

Do not hide destructive behavior behind convention. Require an explicit
confirmation flag and fail before booting the application when it is absent:

```php
if (!$args->flag('force')) {
    fwrite(STDERR, "Refusing to reset the database without --force\n");
    exit(2);
}

/** @var \Kaly\Core\App $app */
$app = require dirname(__DIR__) . '/bootstrap.php';
$app->boot();
```

The flag description tells the user why it exists, while the explicit check
keeps the destructive behavior visible in application code.

## Runtime access

After boot, use the container for application services:

```php
$paths = $app->container()->get(\Kaly\Core\Paths::class);
```

CLI scripts share the same application construction as HTTP through
`bootstrap.php`. If a service is needed both by a module and by scripts, define
it in the application definitions rather than constructing a second container or
service locator.

## Deliberately out of scope

Kaly scripts do not provide short options, combined flags, repeated options,
command nesting, interactive prompts, input validation, shell completion or
colored output. Use a dedicated console package when those features are
required; they are intentionally outside `Args`.
