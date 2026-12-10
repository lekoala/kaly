---
layout: default
title: Make development commands note
nav_exclude: true
---
# Make development commands note

This note records why Kaly uses a root `Makefile` as its contributor command
catalog instead of Composer scripts.

## Decision

Use Make as the primary development interface:

```text
make          # discover the available commands
make test     # run the test suite
make check    # run quality checks
make ci       # run the complete validation suite
make format   # format the sources
```

Composer remains the dependency manager. It is no longer the task catalog for
this repository: dependency events such as `post-install-cmd` or
`post-autoload-dump` may still be used when they are genuinely needed, but
ordinary development commands do not need to boot Composer and PHP merely to
spawn another PHP process.

Make remains optional. Every underlying tool is still directly executable,
for example `vendor/bin/phpunit`, `vendor/bin/phpstan` and `vendor/bin/mago`.
There is no package, generator, DSL or framework around Make: the `Makefile`
is plain text. Its `help` target is deliberately explicit instead of being
generated with `awk`, at the cost of a small amount of duplication.

## Measured overhead

Composer's startup cost depends on the machine, plugins, cache state and PHP
configuration. Measurements on a Linux development machine for this
repository showed the same direction as the original observation, although
not the same magnitude:

| Command shape | Composer script | Make target | Direct command |
|---|---:|---:|---:|
| Public API check | 529.9 ms | 296.4 ms | 258.2 ms |
| One filtered PHPUnit test | 548.3 ms | 279.0 ms | 283.0 ms |

These are medians of repeated local runs, not a benchmark of framework code.
Composer added roughly 250–290 ms to short-lived commands, while Make was
close to direct execution. The absolute saving matters most for short,
frequently repeated commands; it is negligible inside a long full test run.
No PHP code was optimized: the improvement comes from not executing Composer
when it has no work to do.

## Command composition

Make dependencies express task composition directly:

```make
check: lint guard phpstan types format-check api-check
ci: check test test-consumer
```

Variables such as `PHP` and `ARGS` remain ordinary Make variables:

```bash
make test ARGS='--filter ContextualAccessHttpTest'
make phpstan PHP=php8.4
```

## Scope and ecosystem direction

This change establishes the convention in the `lekoala/kaly` repository. The
intended ecosystem direction is to use the same small command surface in the
other Kaly tools and in applications built with Kaly:

- `make` discovers commands;
- `make test` runs tests;
- `make check` runs quality checks;
- `make ci` runs complete validation;
- `make format` applies formatting.

That broader migration should stay incremental and concrete. Generated
application scripts, the scaffolder and the other packages need their own
updates; this note does not impose a `kaly-make` package or another abstraction.
