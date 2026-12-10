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
`bin/`; direct `php bin/...` invocation is the canonical execution path,
`Kaly\Util\Args` defines and validates the input contract, and the file owns
its application logic.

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

`composer run --list` then exposes the script and its purpose. These entries are
the scaffolder's current compatibility behavior, not a required execution path;
direct invocation remains canonical. Unrelated Composer scripts and descriptions
are preserved. If the same name already has a different command or description,
scaffolding stops instead of overwriting it.

Colon-separated names create flat, predictable files: `db:seed` becomes
`bin/db-seed.php`. No autoload refresh is needed for a PHP file in `bin/`, so
`make:script` never runs `composer dump-autoload`.

Run the script directly:

```bash
php bin/db-seed.php --force
```

If the generated Composer entry is kept, `composer db:seed -- --force` remains
available as a compatibility alias, but it is not needed to execute the script.

`kaly init` currently also registers `composer serve` as a compatibility alias,
described as “Start the PHP development server”. The canonical command is
`php -S 127.0.0.1:8000 -t public public/index.php`; see
[Serving](../serving.md).

## Generated script shape

The generated file is deliberately small and editable. One `Args::cli()` call is
the program boundary; only valid input reaches the application bootstrap:

```php
<?php

declare(strict_types=1);

use Kaly\Util\Args;

require_once dirname(__DIR__) . '/vendor/autoload.php';

$args = Args::cli($argv, description: 'Populate the database with demo content');

/** @var \Kaly\Core\App $app */
$app = require dirname(__DIR__) . '/bootstrap.php';
$app->boot();

// Your script goes here.
```

Help is therefore available before construction and boot. It still works when
configuration, database access or another infrastructure dependency is broken.
Input errors also stop before boot, so a malformed command cannot mutate data.
The bootstrap PHPDoc annotation is fully qualified so static analysis and IDEs
know the exact application type.

The command never boots the application during generation. The generated file is
not a plugin or framework-managed command class: edit it like any other
application file.

## Declare the input contract

`Args::cli()` accepts simple arrays. Use a list for a declaration without a
description, or `name => description` for self-documenting declarations:

```php
$args = Args::cli(
    $argv,
    flags: [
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

$force = $args->flag('force');
$format = $args->value('format') ?? 'json';
$archive = $args->positional('archive');
```

The declaration is the contract. Everything the script accepts is declared and
documented, and everything declared is validated before the rest of the script
runs:

- declared positionals are required;
- no undeclared positional is accepted;
- positional values are readable by name or zero-based index;
- unknown or repeated options, missing option values, missing required arguments
  and unexpected positional arguments are input errors;
- reading an undeclared flag, option or positional is a programming error.

The generated usage is derived from the same declarations used for parsing, so
the help cannot drift from the accepted flags, options and arguments:

```text
Reset and import an archive

Usage:
  bin/import.php [--force] [--help] [--format <format>] <archive>

Options:
  --force            Required because existing records are deleted
  --help             Show this help
  --format <format>  Output format

Arguments:
  archive  Archive to import
```

Positionals have no variadic or optional form. The declaration is the exact list
of required positional arguments; an empty declaration accepts none. Use separate
scripts or a value option when the operation needs a variable shape.

## `cli()` conventions

`Args::cli()` is the conventional boundary of a `bin/*.php` script. It owns the
standard input handling and process exit codes:

| Situation | Behavior |
| --- | --- |
| `--help` | Automatic, with no declaration needed |
| Help requested | Usage on STDOUT, exit 0 |
| Unknown option | Short error on STDERR, exit 2 |
| Repeated option | Short error on STDERR, exit 2 |
| Missing value | Short error on STDERR, exit 2 |
| Missing required argument | Short error on STDERR, exit 2 |
| Unexpected positional argument | Short error on STDERR, exit 2 |
| `--help --unknown` | Help on STDOUT, exit 0 |
| `-- --help` | Literal positional argument, not a help request |
| `--format=--help` | Literal option value, not a help request |
| Error in the declaration itself | Programming error, not caught |
| Business error after parsing | The script's responsibility |

Input errors print one short message followed by `Run with --help for usage.`;
they do not print the full usage. Programming errors use plain `Kaly\Ex` and are
not converted to exit 2. Invalid user input uses the more specific
`Kaly\Util\ArgsInputException`.

`help` is reserved for this convention as an option. It is always a flag;
declaring it in `flags` only customizes its description, while declaring it as a
value option is a programming error. A positional argument may be named `help`:
positional arguments and `--` options occupy separate input namespaces.

Help precedence follows the option grammar rather than a string search in
`$argv`. `--help` does not count after `--` or inside `--format=--help`. In
`--format --help`, the separated value is missing because dash-prefixed tokens
are not consumed as values; `--help` is then read as an option, so help wins and
the command exits 0.

Automatic help and process exits belong only to `cli()`. Code after the call —
normally the bootstrap — does not run for help or invalid input.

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

## `parse()` for custom boundaries

Use `Args::parse()` only when the script deliberately handles output and exit
codes itself. It has the same positional and option validation as `cli()`, but
it never prints and never exits. It throws `ArgsInputException` for invalid
user input and plain `Kaly\Ex` for declaration or accessor programming errors.

Unlike `cli()`, `parse()` does not add `help` implicitly. Declare it when the
custom boundary handles it:

```php
try {
    $args = Args::parse($argv, flags: ['help'], description: 'Import data');
} catch (ArgsInputException $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(2);
}

if ($args->flag('help')) {
    fwrite(STDOUT, $args->usage());
    exit(0);
}
```

Prefer `Args::cli()` unless these conventions are genuinely wrong for the script.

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
command nesting, interactive prompts, domain input validation, shell completion
or colored output. Use a dedicated console package when those features are
required; they are intentionally outside `Args`.
