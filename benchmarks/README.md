# Boot and HTTP profiling

Start with the [0.21 comparison](http-0.21.md) for the current results,
including raw measurements and commands. The earlier preview and prototype
results below retain their original scope and workloads.

Run from the framework checkout with development dependencies installed.
The scripts and this report are excluded from release archives.

## Lazy conditional view and input capabilities on 2026-12-21

This probe asks why a shared-nothing PHP-FPM static request costs more than
the same framework request in a persistent worker. It uses a production-shaped
minimal application (one module, one string action), PHP 8.6.1, OPcache
without JIT, `zend.assertions=-1` and Composer's authoritative classmap. The
baseline is revision `2453515`; the candidate passes factories for the view
responder and input mapper instead of constructing those conditional object
graphs during boot. The exception handler deliberately remains boot-critical:
a broken recovery service must reject the application before request work can
change session or cookie state.

Variants cannot share one PHP process because their classes have the same
names. The measurement therefore used two otherwise identical PHP-FPM
containers, one static worker each, pinned to the same host CPU, then
alternated 500 randomized rounds after 100 warm-up requests per variant.
Values are milliseconds per request except counts and memory. The paired
delta is the median per-round lazy-minus-baseline difference, with the 10th
and 90th percentiles in brackets.

| Measure | Baseline median | Lazy median | Paired delta |
| --- | ---: | ---: | ---: |
| boot wall time | 0.320 ms | 0.291 ms | -0.028 ms [-0.065, 0.017] |
| total PHP CPU | 0.562 ms | 0.534 ms | -0.028 ms [-0.104, 0.056] |
| classes/interfaces after boot | 370 | 363 | -7 exactly |
| PHP memory after boot | 468.2 KiB | 466.1 KiB | -2.1 KiB exactly |

Per-round timings remain noisy because the effect is small; both upper
percentiles cross zero. The batch structure is nevertheless consistent: each
of the five 100-round batch medians reduced boot time by 0.027–0.034 ms and
total PHP CPU by 0.019–0.033 ms. Autoloading, `App` construction, PSR-7
request creation and request handling medians did not move consistently. The
saving is therefore a modest boot-time composition reduction, not a changed
string action. The exact class count and memory reduction are structural
evidence; timings are local evidence on this host, not a portable throughput
prediction. Raw samples are retained in
[boot-lazy-conditional-core-2026-12-21.json.gz](results/boot-lazy-conditional-core-2026-12-21.json.gz).

The remaining boot cost is not accidental duplication that a cache can simply
remove: PHP-FPM isolation requires rebuilding userland service objects and
their per-process reflection state for every request. OPcache and preloading
share immutable code descriptions, not mutable object instances or request
state. Lazy factories are a composition plan: they delay construction, while
the services they eventually return stay container-owned.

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

## HTTP cycle including request creation and emission

`http.php` runs the built-in demo through `App::run()` with fixed server
globals and four request headers including `Accept-Language: en-US,en;q=0.9`.
The JSON controller is loaded only by this script. Only the `files` case
installs the demo's two development middlewares. Each process boots once,
warms the route once, then checks the status and captures the body after
each timed call. CLI output buffering exercises the emitter without measuring
network transfers, a web server, or FPM startup.

```sh
for scenario in text json html head missing files; do
    php -d zend.assertions=-1 -d opcache.enable_cli=1 benchmarks/http.php "$scenario" 1001
    zendtop run --summary -o "/tmp/http-$scenario.ztp" -- php -d zend.assertions=-1 -d opcache.enable_cli=1 benchmarks/http.php "$scenario" 301
done
```

PHP 8.6.0, DI and TPL 0.8.0, framework revision `0da59e8`. Wall times are
medians of seven uninstrumented process medians. Shares use inclusive time
in the Zendtop call tree below `Kaly\Benchmarks\cycle`, divided by the time
in `App::run` there. The whole-process summary includes cold autoloading.
The three stages exclude some work in `run()` itself.

| Scenario | Warm µs | Request from globals | Handle | Emit |
| --- | ---: | ---: | ---: | ---: |
| String, 11 bytes | 26.2 | 25% | 67% | 6% |
| JSON, 27 bytes | 21.8 | 27% | 65% | 7% |
| HTML, 187 bytes | 39.2 | 18% | 76% | 5% |
| HEAD on the HTML route | 40.9 | 19% | 74% | 6% |
| Missing route, 404 | 26.0 | 24% | 69% | 6% |
| String with both development middlewares | 33.9 | 21% | 73% | 6% |

Within the string case, routing consumed 26.9% of the full cycle, language
selection 10.8%, controller dispatch 8.1% and response preparation 6.0%.
Outgoing processing and commit together took about 0.5% with no session or
cookies. On the JSON case serialization alone took 1%. The two controllers
have different signatures and routes, so the timings do not rank formats.
HTML response preparation included rendering and took 35.3%. HEAD renders
the same view before dropping the body to preserve GET metadata.

### Exploratory comparison

Two temporary variants used the same preload harness for baseline and
candidates. One skipped `isOwnedAction()` in `isRoutableAction()` when the
ownership map was empty. The other used `explode()` in `MediaType::splitOn()`
only for a single-byte delimiter and a header containing no double quotes.
The existing parser still handled quoted values. Nine randomized runs per
variant used 2,001 warm requests per process without Zendtop.

| Median µs | Baseline | Ownership check only | Header split only | Both |
| --- | ---: | ---: | ---: | ---: |
| String | 27.04 | 25.75 | 26.08 | 24.04 |
| JSON | 22.63 | 21.67 | 21.50 | 20.75 |

These are workload-specific estimates. Check explicit routes, quoted
headers and requests without language preferences before generalizing.
No runtime changes are part of this benchmark.

## Compare committed implementations

Run from the root with a normal Composer development autoloader (no optimized
class map). The optional Python 3 driver extracts each revision's `src/`
into a temporary directory, using the current benchmark, demo and vendor
tree for all variants. Choose revisions compatible with that dependency set.

```sh
python3 benchmarks/compare.py 29aed6c HEAD --output /tmp/http.json.gz
php -d zend.assertions=-1 benchmarks/http.php mixed 501 handler
php -d zend.assertions=-1 benchmarks/http.php form 501 sapi
```

Cold boot measures application construction and boot after Composer startup.
Cold request adds the first call to `run()` including emission. Each process
provides both cold measurements, then one warm series. Handler mode reuses
a PSR-7 input. SAPI mode rebuilds from globals and captures emitted bytes.
Both check status and body outside the timer. CLI cannot list emitted headers,
so the driver compares the PSR-7 header set, status and body across revisions
via a response fingerprint. Fixtures have no persistent session or cookies.
The original six scenarios include browser language negotiation. The catalog
fixture adds a constructor-injected controller, conventional routing alongside
a localized table (`mixed`), its protected action (`owned`), the declared URL
(`explicit`), a parsed POST (`form`) and 50 named URLs (`links`).

The driver rotates revision order and prints median ± median absolute deviation
in microseconds, using process medians for warm series. The compressed JSON
retains every sample in nanoseconds, source revisions, dependency versions
and PHP configuration (version, SAPI, assertions, CLI OPcache, JIT and app
debug flag). The `harness` field maps each script and fixture path to its
working-tree SHA-256 digest, including untracked files under `demos/app`
and `benchmarks/site`. The driver checks these digests again before saving
and rejects a run if the inputs changed. Keep profiler runs separate.
