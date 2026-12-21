---
layout: default
title: Utilities
nav_order: 28
---
# Utilities

Small framework-independent foundations shared by the domain, the
application and Kaly itself. The PHP classes are the reference — signatures,
contracts and edge cases live in their docblocks — this page only maps the
territory. See [Building a Kaly application](application-structure.md) for the
boundary rule: `Domain` and `Application` may use `Kaly\Util` and `Kaly\Clock`
because they carry no HTTP or runtime state.

## Time

Two questions, two answers:

- **What time is it?** Inject `Psr\Clock\ClockInterface`, bound by default to
  `Kaly\Clock\SystemClock` (PHP default timezone, or an explicit one), and
  replace it with `Kaly\Clock\FrozenClock` in tests. See the
  [time dependency conventions](application-structure.md#time-dependencies).
- **Is this string a valid date?** Use `Kaly\Util\Dates`, described below.

## Dates

`Kaly\Util\Dates` strictly parses the three representations the web keeps
handing over: `Y-m-d` dates, `H:i` or `H:i:s` times and RFC 3339 instants with an
explicit offset. It returns plain `DateTimeImmutable` values.

`Dates::compareDate($left, $right)` compares the calendar dates of two
`DateTimeInterface` objects and returns `-1`, `0` or `1`. It reads each date
in its own timezone, ignores the time and modifies neither object. It does
not convert timezones or compare instants: the same instant can have different
calendar dates in different timezones.

Conventions to know:

- Throwing factories (`date()`, `instant()`, `at()`) for already-validated
  boundaries, nullable `try*` twins for user input, `is*` predicates for
  guards — the same strict-by-default shape as the JSON boundary.
- For `date()` and `at()`, a missing timezone means the PHP default timezone
  (as with `SystemClock`); `''` falls back to `UTC`.
- `instant()` and `tryInstant()` require and preserve the input offset;
  they never use the PHP default timezone. Use native `setTimezone()` to
  convert the result to another timezone.
- `isDate()` is a pure calendar check while `date()` guarantees a real local
  midnight: a midnight skipped by a DST transition is rejected, and an
  unknown timezone string always throws, even when the value is invalid too.
- The instant subset is narrow on purpose: a `T` separator in either case,
  seconds `00`–`59`, optionally 1 to 6 fractional digits, offset `Z` (either
  case) or `±HH:MM`.
  Leap seconds and the unknown `-00:00` offset are rejected.

For durations, intervals and richer calendar arithmetic, use
`brick/date-time`, `bakame/tokei` or Carbon.

### Parsing vs. application conventions

`Dates` validates common date and time representations. Source-specific
conventions, such as database zero dates, import formats and missing-value
sentinels, belong to their respective adapters.

Applications define timestamp storage formats and precision at the persistence
boundary. Use `Dates::instant()` to validate supported RFC 3339 values, and
native `DateTimeImmutable` operations for timezone conversion and formatting.
Checking an exact canonical storage representation belongs in the application's
persistence codec.

## Civil values

Kaly's civil types are immutable, validated representations independent of
any timezone. Use them for application signatures and input DTOs.

| Type | Canonical form | Example |
| --- | --- | --- |
| `Kaly\Time\CivilDate` | `YYYY-MM-DD` | `2026-11-29` |
| `Kaly\Time\CivilTimeOfDay` | `HH:MM:SS` with an optional fraction | `09:30:00.12` |
| `Kaly\Time\CivilDateTime` | a civil date and time joined with `T` | `2026-11-29T09:30:00.12` |

`parse()` returns `null` for invalid input. An input time may omit seconds,
which default to zero. Fractions follow the seconds and accept one to nine
digits. The canonical form removes trailing fractional zeros and omits a zero
fraction. `toString()`, string conversion and JSON serialization produce that
form. Comparisons preserve the order and precision of the civil values.

Both occurrences of an ambiguous local time share the same
`CivilDateTime` representation. A local time skipped by a timezone transition
can also be represented. Resolving it to an instant requires the application's
timezone and resolution policy. Localized rendering via kaly-tpl can display
less precision than the canonical form.

The default `InputMapper` accepts these classes directly. The civil contracts
also let applications use their own types or adapters.

## Values in, values out

**Types narrows. Cast converts. Assert guarantees. Lists and Arr transform.**

- `Kaly\Util\Json` decodes JSON and provides a small `*Relaxed` family for
  hand-written configuration. `decodeMap()` requires a top-level JSON object
  and `decodeList()` requires a top-level JSON array. Both reject malformed
  JSON with `JsonException`.
- `Kaly\Util\Types` narrows one decoded field at a time (`stringOrNull()`,
  `nonEmptyStringOrNull()`, `listOrEmpty()`, `stringsOf()`, `arraysOf()`,
  `instancesOf()`, …). The `*Of()` members reject non-list inputs and return
  an empty list. Anything carrying domain semantics — statuses, domain dates,
  ids — stays in the domain.
- `Kaly\Util\Cast` coerces loose input (form fields, env vars, url segments)
  and returns `null` on failure instead of throwing.
- `Kaly\Util\Assert` guarantees invariants and throws `Kaly\Ex` on failure,
  including when PHP assertions are disabled. Use the value returned by
  type-specific methods, as in `$id = Assert::positiveInteger($data['id'] ?? null)`.
  Use `Assert::that($min <= $max, 'Minimum must not exceed maximum')` for an
  arbitrary condition. User-facing request validation with collected errors
  stays with `Kaly\Validation\Validator`.
- `Kaly\Util\Lists` returns zero-based lists. `filter()`, `nonNull()`,
  `instancesOf()` and `unique()` accept any array, discard its keys and
  preserve value order. `nonEmptyStrings()` accepts strings and drops only
  `''`, preserving whitespace and `'0'`. `unique()` deduplicates int, string
  and enum values by strict equality, so `1` and `'1'` stay distinct.
  Unsupported values raise `Kaly\Ex`. `split()` splits a string, trims each
  part and drops empty parts; `trim: false` preserves whitespace inside the
  parts. `Lists::instancesOf()` accepts associative arrays while
  `Types::instancesOf()` returns an empty list for these inputs.
- `Kaly\Util\Arr` merges arrays with `mergeDistinct()` and maps values while
  preserving their keys with `mapAssoc()`. `indexBy($values, $key)` and
  `groupBy($values, $key)` derive keys from values. Both require int or string
  keys and follow PHP's key normalization, so `1` and `'1'` identify the
  same entry. `indexBy()` throws `Kaly\Ex` on a duplicate, including one whose
  previous value is `null`. `groupBy()` returns lists in input order and
  orders the groups by first occurrence.

> Assert guarantees an expected invariant. It does not sanitize, coerce, filter, or validate user input.

Default messages for type assertions describe the failure without disclosing
the received value. Pass a string to replace the default, including `''`.
`Assert::that()` requires a message.

### JSON object keys and encoding errors

`Json::decodeMap('{}')` returns `[]` and `Json::decodeMap('{"0":"x"}')`
returns `[0 => 'x']` because PHP converts integer-string object keys to integers.
`Types::mapOrEmpty()` and `Assert::isMap()` check that a PHP array has only
string keys. The JSON decoder checks the original container shape.

`Json::encode()` replaces invalid UTF-8 with U+FFFD by default and throws
`JsonException` for other encoding errors. The `JSON_INVALID_UTF8_IGNORE` flag
drops invalid bytes. The `JSON_PARTIAL_OUTPUT_ON_ERROR` flag takes precedence
over throwing and allows partial output.

## Environment, strings, files

- `Kaly\Util\Env` reads deployment values for `module/config.php`. `App` loads
  `.env.local` before `.env`; process environment wins. Details in [App](app.md).
- `Kaly\Util\Str` (multibyte case, slugs, encoding), `Kaly\Util\Fs`
  (dot-segment guard, recursive helpers) and `Kaly\Util\Base64Url` round out
  the toolbox.
- `Kaly\Util\Args` validates the input contract of a `bin/*.php` script and
  generates usage from the same declarations. `Args::cli()` is the conventional
  script boundary; `Args::parse()` remains the pure parser. See the
  [console recipe](recipes/console.md#declare-the-input-contract).

### Filesystem paths

Use `Fs::join(string ...$segments)` to compose filesystem paths:

```php
$databaseFile = $paths->data('database.sqlite');
Fs::ensureDir($paths->public('uploads'), 0o775);
```

`join()` ignores empty strings, preserves `"0"` and filesystem roots (Unix,
Windows drives and UNC shares), and uses `DIRECTORY_SEPARATOR` at junctions.
Interior separators are unchanged and trailing separators are removed.
Only the first non-empty segment may be rooted or carry a Windows drive prefix;
later rooted or drive-prefixed segments throw `Kaly\Ex`.
It does not require an existing path, call `realpath()` or resolve `.` / `..`.
It is not a path traversal security boundary.

`Fs::dir()` removes trailing separators while preserving roots.

`Fs::relativePath($base, $path)` strips the base directory and its separator
at a directory boundary: `/app/modules/Foo/src` relative to `/app` becomes
`modules/Foo/src`, while `/application/src` remains unchanged. This operation
is lexical, accepts both separator styles and compares case-sensitively.

`Fs::putFile()` creates the parent directory when needed and throws `Kaly\Ex`
when the write fails or is incomplete. It returns `void`: a successful return is
the success guarantee.

`Fs::removeDir()` removes a directory recursively, removing symlinks and Windows
junctions themselves without following their targets. A missing directory is a
no-op; an existing non-directory path or a removal failure throws `Kaly\Ex`.

`Fs::getFile()` throws `Kaly\Ex` when the file cannot be read: an empty existing
file still returns `''`, while a missing or unreadable file is a failure. Guard
genuinely optional reads explicitly, for example
`is_file($path) ? Fs::getFile($path) : ''`. `Fs::contentType()` falls back to
`application/octet-stream` when MIME detection fails, including with Kaly's
error handler enabled.

`Fs::ensureDir($directory, $mode = 0o755)` creates directories recursively and
tolerates another process creating the directory concurrently. Creation failures
throw `Kaly\Ex`. The mode is subject to umask, is ignored on Windows, and does
not change permissions on existing directories.
