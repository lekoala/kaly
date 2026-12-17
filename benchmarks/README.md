# Boot and HTTP profiling

Run from the framework checkout with development dependencies installed.
The scripts and this report are excluded from release archives.

## Compare registration policies

```sh
php -d zend.assertions=1 benchmarks/boot.php --synthetic=100 --unused=20
php -d zend.assertions=1 benchmarks/boot.php --synthetic=100 --unused=20 --no-eager
```

This generates five modules with 20 controllers and 20 unused service classes
each. Child processes inherit the requested assertion setting. Repeat with
`-d zend.assertions=-1` as a control. Compare runs on the same machine and
check the status code. The class count and retained PHP memory are deltas
from immediately after Composer autoloading to the end of boot.

## Profile real requests

`profile.php` accepts a demo directory, path, assertion policy (`on` or `off`)
and request count. It boots once and requires HTTP 200 on every GET. One
request isolates startup. Larger counts highlight repeated work. Use plain
PHP for timings and Zendtop for attribution.

```sh
php -d zend.assertions=1 benchmarks/profile.php demos/app / on 51
php -d zend.assertions=1 benchmarks/profile.php demos/app /simple-module off 51
php -d zend.assertions=1 benchmarks/profile.php ../kaly-demo-app /docs off 51
zendtop run --summary -o /tmp/contact.ztp -- php benchmarks/profile.php ../kaly-demo-app /docs/contact off 301
zendtop run --summary -o /tmp/api.ztp -- php benchmarks/profile.php ../kaly-demo-app /api/openapi.yaml on 301
```

Use a disposable checkout of kaly-demo-app with its dependencies installed,
normal PSR-4 autoloading (no optimized class map), and external integrations
disabled. The script runs its bootstrap with this checkout's Kaly and DI
sources. This tests runtime compatibility independently of Composer constraints.
The built-in demo includes its file server and sensitive path middleware.
Neither path measures network I/O or response emission. Requests do not replay
cookies, so the contact form opens a fresh native session on each request.

## DI 0.8 preview on 2026-12-17

PHP 8.6.0 CLI, warm OPcache file cache, assertions enabled. Kaly at
`2a8e637` with DI 0.7.2 compared with the application switch on DI
`d222f56`. The built-in demo used TPL `a72111f`. The external demo at
`fff06f7` used its locked TPL 0.7.0. The comparison used temporary autoload
overrides for each revision. Times below are milliseconds, measured without
Zendtop over 21 processes per variant after three warmups. Each process
handled 51 requests. The last column uses the median of the 50 subsequent
requests per process. Compare columns within a row, not across runs.

| GET | Boot 0.7.2 | Boot on | Boot off | First on | First off | Warm on / off |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| `/` | 6.05 | 6.05 | 5.48 | 2.54 | 2.60 | 0.058 / 0.055 |
| `/simple-module` | 5.58 | 5.49 | 5.35 | 1.77 | 1.94 | 0.020 / 0.019 |
| `/docs` | 8.94 | 9.08 | 7.42 | 3.23 | 3.05 | 0.102 / 0.103 |
| `/docs/contact` | 8.23 | 8.30 | 7.21 | 6.20 | 7.22 | 0.278 / 0.277 |
| `/api/openapi.yaml` | 8.39 | 8.32 | 7.33 | 1.78 | 1.75 | 0.031 / 0.031 |

Disabling registration assertions reduced boot classes from 66 to 61 in
the built-in demo and from 104 to 90 in the external demo. Retained memory
fell by about 11 and 599 KiB respectively under this OPcache configuration.
The first contact request consumed most of its boot saving. Rebuilding the
external app 101 times in one process with the explicit shared layout and TPL
`a72111f` took 0.290 ms on and 0.280 ms off per boot (medians).

The synthetic case above took 8.31 vs 5.18 ms at boot over 15 processes,
160 vs 56 classes and 1979 vs 1946 KiB. Warm requests took 0.014 ms in both
runs. With assertions compiled out, both policies loaded 56 classes and
retained 1946 KiB. These observations are local baselines, not CI thresholds.

### Where to investigate next

Zendtop 0.2.0 profiles over 301 requests showed the following.

- On the contact form, measure session storage with returning cookies before
  changing session handling. Opening and closing fresh sessions dominated
  self time. The form renderer also called its escape helper 126 times per
  request. Inspect repeated attribute construction while preserving escaping.
- On the docs page, six named URLs were generated per request. Measure a
  longer list before optimizing route lookups. Keep locale and duplicate
  route checks intact.
- On the simple route, the development file server checks filesystem
  containment. Measure with static files served upstream before tuning routing.
- The API and warm worker timings show little reason to cache DI composition.
  The main observed benefit is avoiding unused autoloads during boot.

## Follow-up with released DI and TPL 0.8.0

Kaly `d726530` and the explicit demo layout at `2b4203e` were exercised with
the published DI and TPL packages. The demo's own lock still targets Kaly
0.20 and DI 0.7. The profile script substitutes the framework checkout and
its DI installation. With assertions enabled, the docs page again loaded
104 classes during boot by default and 90 with the opt-out.

### A longer guide list

To isolate link volume, use a disposable demo checkout and temporarily
replace the body of `Docs\Guide\GuideRepository::all()` with the following
fixture, varying the bound between 2, 50 and 100. Only GET /docs is measured.
The fixture creates distinct slugs for generation and leaves the route
table, template, escaping, layout and middleware unchanged.

```php
$rows = [];
for ($i = 0; $i < 50; $i++) {
    $rows['guide-' . $i] = self::GUIDES['deploying'];
}
return $rows;
```

```sh
php -d zend.assertions=-1 -d opcache.enable_cli=1 benchmarks/profile.php ../kaly-demo-app /docs on 101
zendtop run --summary -o /tmp/links.ztp -- php -d zend.assertions=-1 -d opcache.enable_cli=1 benchmarks/profile.php ../kaly-demo-app /docs on 101
```

| Guides | Named URLs per request | Warm GET, median of seven runs | Router::url inclusive / App::handle inclusive |
| ---: | ---: | ---: | ---: |
| 2 | 6 | 0.048 ms | 13% |
| 50 | 54 | 0.181 ms | 31% |
| 100 | 104 | 0.311 ms | 37% |

The ratios come from separate Zendtop runs including the first request.
They describe instrumented execution and do not predict a speedup.
At 50 guides, the 101 requests spent 11.19 ms in named URL generation,
including 3.94 ms in `TableResolver::path()`. Locale selection and mount
lookup together took under 1 ms. The route table and the module's claim
produced 107 `byName()` calls per request for 54 links. The second lookup
protects against ambiguous names. Before changing that logic, vary table
size and claim count independently. Also test whether reusing placeholder
names from route compilation helps on localized paths. Preserve collision
detection, locale validation, query parameters and segment encoding.

For sessions, the contact controller requests a CSRF token while building
the form. Separate time waiting for the session lock from time holding it
by comparing fresh cookies, returning cookies and overlapping requests for
one session. The sequential profile cannot establish contention. For forms,
look for redundant work using representative output comparisons before
considering any change to escaping.
