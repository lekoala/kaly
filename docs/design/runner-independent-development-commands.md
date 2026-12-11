---
layout: default
title: Runner-independent development commands note
nav_exclude: true
---
# Runner-independent development commands note

This note records why Kaly documents direct development commands instead of
using Composer scripts or standardizing on a task runner.

## Decision

Invoke development tools directly through their Composer-installed binaries:
`vendor/bin/phpunit`, `vendor/bin/phpstan`, `vendor/bin/mago` and similar
entry points. These direct invocations are the canonical execution path.

Composer remains responsible for dependency installation, autoloading and the
`vendor/bin` proxy files. It is not the repository's task catalog: ordinary
development commands do not need to boot Composer and PHP merely to spawn
another PHP process. Composer dependency events such as `post-install-cmd` or
`post-autoload-dump` may still be used when they are genuinely needed.

No task runner is required or standardized at this stage. Make, Just, Task,
Mise and similar tools may wrap the same commands locally when a project or
developer chooses one, but they are optional conveniences rather than Kaly
conventions. The runner and development-environment manager choices are
evaluated independently through real usage in `kaly-blog` before any ecosystem
standard is proposed.

CI uses the direct commands as ordinary shell steps. Validation therefore does
not depend on Make, Composer scripts or any other task runner. This decision
does not change the test engine.

The examples use POSIX shell syntax. On native Windows, invoke Composer's
`.bat` binary proxies or use a POSIX-compatible shell such as Git Bash, WSL or
the containerized environment being evaluated. Composer's proxy generation was
verified locally with `COMPOSER_BIN_COMPAT=full` (`vendor/bin/phpunit.bat`),
but executing that proxy on native Windows remains part of the environment
evaluation. Direct invocations use the `php` executable selected by `PATH`;
when an explicit interpreter is needed, call it directly, for example
`php8.4 vendor/bin/phpunit`.

## Measured overhead

Composer's startup cost depends on the machine, plugins, cache state and PHP
configuration. Measurements on a Linux development machine for this
repository confirmed the original observation's direction, although not its
magnitude:

| Command shape | Composer script | Direct command |
|---|---:|---:|
| Public API check | 529.9 ms | 258.2 ms |
| One filtered PHPUnit test | 548.3 ms | 283.0 ms |

A temporary Make probe was close to direct execution (296.4 ms and 279.0 ms
respectively), but Make is not adopted as a standard from this measurement.
The absolute saving matters most for short, frequently repeated commands; it
is negligible inside a long full test run. No PHP code was optimized: the
improvement comes from not executing Composer when it has no work to do.

## Verification recipe

Project verification recipes are illustrative compositions of direct commands,
not a required runner interface. Their names are semantic stage names: they do
not depend on Make, Just, Task, Mise or Composer scripts.

- `format-check`: `vendor/bin/mago fmt --check src tests demos bin/kaly`
- `lint`: `vendor/bin/mago lint --minimum-report-level warning src tests demos bin/kaly`
- `guard`: `vendor/bin/mago guard --minimum-report-level error`
- `types`: `vendor/bin/mago analyze tests/TypeInference/Mago`
- `phpstan`:
  - `vendor/bin/phpstan analyse src bin/kaly --memory-limit=-1`
  - `vendor/bin/phpstan analyse tests demos -c phpstan-tests.neon --memory-limit=-1`
- `api-check`: `php tools/public-api.php`
- `test`: `php -d zend.assertions=1 vendor/bin/phpunit`
- `test-consumer`: `php tools/consumer-proof.php`
- `format`: `vendor/bin/mago fmt src tests demos bin/kaly`

The conceptual composition remains runner-independent:

```text
check = format-check + lint + guard + types + phpstan + api-check
ci    = check + test + test-consumer
```

Assertions disabled, coverage or focused PHPUnit execution remain direct
tool invocations with the relevant PHP flag or PHPUnit option. A runner may
express these stages as dependencies, but must not become necessary to
discover or execute them.

## Optional Bun contributor interface

The repository carries a small root `package.json` and `bunfig.toml` as an
experiment for contributors who already use Bun. They mirror the direct
commands; they are not required to contribute, are excluded from Composer
package archives and are not used by CI. This is a convenience interface, not
the adoption of Bun as the ecosystem runner.

The configuration disables Bun's implicit `.env` loading and selects the Bun
shell explicitly. Linux verification with Bun 1.4.5 covered argument forwarding
with spaces, failure propagation in a composed recipe, disabled `.env` loading
and stopping the PHP development server through a process-group interrupt.
Native Windows execution remains part of the separate environment evaluation.

Use explicit `bun run <recipe>` invocations rather than native-looking Bun
shortcuts. No `bun install` is needed because the file declares no JavaScript
dependencies.

## Scope and ecosystem direction

This change applies to the `lekoala/kaly` repository. The scaffolder now
follows the same direction for new files: it generates directly executable PHP
scripts without adding Composer task entries. Existing generated applications
keep the Composer scripts they already own, and the other packages need their
own concrete updates. This note does not impose a `kaly-make` package, a
task-runner DSL or another abstraction.
