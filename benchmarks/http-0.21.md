# HTTP runtime investigation for Kaly 0.21

The main improvement is on small warm responses. On this machine the median
simulated SAPI cycle fell by 2.42 µs for text and 2.08 µs for JSON. No
consistent cold-start gain emerged. This comparison holds DI and TPL fixed
at 0.8.0 and uses default eager assertions with PHP assertions compiled out.

## Reproduce

From the repository root with a non-optimized Composer development install,
PHP 8.6.0 CLI, Nyholm PSR-7 1.8.3, CLI OPcache enabled, JIT and debug off:

```sh
python3 benchmarks/compare.py 29aed6c ad468a3 --runs 8 --requests 501 --output /tmp/http.json.gz
php -d zend.assertions=-1 -d opcache.enable_cli=1 -d opcache.jit=disable benchmarks/probe.php locale 2001
php -d zend.assertions=-1 -d opcache.enable_cli=1 -d opcache.jit=disable benchmarks/probe.php urls 101
php -d zend.assertions=-1 -d opcache.enable_cli=1 -d opcache.jit=disable benchmarks/probe.php request 501
zendtop run --summary -o /tmp/text.ztp -- php -d zend.assertions=-1 -d opcache.enable_cli=1 benchmarks/http.php text 301
```

[HTTP samples](results/http-0.21.json.gz) include exact commits, installed
packages, response fingerprints, medians and median absolute deviations.
[Investigation samples](results/investigations-0.21.json.gz) include the
three ownership variants, targeted probes and selected Zendtop counters.
Decompress either file as JSON. Probes emit one JSON array per workload
with its name, nanosecond samples and a result digest. Pass an extracted
`src` directory as the last argument to probe another revision.

The same harness from `ad468a3` alternated source trees for 352 fresh PHP
processes. Each measured construction and boot after Composer startup,
then the first request including that boot, then 501 warm calls in one
mode. Warm figures use the median of eight process medians. SAPI uses
simulated globals and captures the emitter in a CLI output buffer. This
excludes network, PHP-FPM and client latency. All response checks agreed
including PSR-7 headers, status and emitted bytes. CLI cannot inspect the
actual headers sent over a network. Some local validation ran concurrently.
Treat small differences near the reported dispersion as inconclusive.

| Scenario | Boot ms | Boot + first ms | Warm handler µs | Warm SAPI µs |
| --- | ---: | ---: | ---: | ---: |
| text | 19.73 → 19.45 | 25.91 → 25.12 | 15.27 → 13.33 | 25.77 → 23.35 |
| json | 19.46 → 19.51 | 25.67 → 25.14 | 13.35 → 11.48 | 21.56 → 19.48 |
| html | 19.61 → 19.40 | 28.10 → 27.33 | 23.92 → 22.00 | 38.21 → 35.73 |
| head | 19.56 → 19.28 | 27.72 → 27.01 | 24.96 → 22.96 | 40.15 → 36.88 |
| missing | 20.36 → 19.66 | 26.32 → 25.64 | 17.33 → 15.35 | 25.62 → 23.27 |
| files | 19.97 → 19.86 | 27.17 → 26.50 | 19.71 → 17.56 | 33.06 → 30.75 |
| mixed | 18.88 → 18.63 | 25.10 → 25.06 | 12.77 → 12.40 | 21.08 → 20.90 |
| owned | 18.50 → 18.80 | 25.89 → 26.66 | 17.29 → 15.21 | 26.69 → 23.92 |
| explicit | 18.38 → 18.21 | 24.78 → 24.42 | 9.77 → 9.40 | 17.27 → 17.02 |
| form | 19.08 → 19.82 | 26.66 → 26.13 | 14.75 → 14.46 | 24.75 → 24.15 |
| links | 19.28 → 19.62 | 25.98 → 26.70 | 81.29 → 82.04 | 94.67 → 93.00 |

## What changed

- **Headers** (`7e96fdb`). Single-byte separators use PHP's splitter only
  when there are no double quotes. The previous parser matched all 391,909
  differential cases, spanning strings up to six characters from a six-symbol
  alphabet and seven delimiters. Empty and multibyte delimiters retain
  their previous behavior.
- **Ownership** (`15f2bff`). Skip reflection for an empty ownership map.
  Nine rotating runs of 2,001 handler calls compared the original, empty-map
  check and membership-before-reflection versions on top of `7e96fdb`.
  Text took 14.25 / 13.83 / 13.79 µs, mixed 12.33 / 12.29 / 12.17,
  protected 14.88 / 14.88 / 14.83 and form 13.88 / 13.88 / 13.71.
  Reordering would build canonical keys for missing methods. Its small
  differences did not justify changing lookup order.
- **Language** (`632be8c`). Validate against the same pattern as parsing
  without allocating captures or throwing for an invalid preference.
  Normalize the input once, bypass empty headers and compare quality and
  position without temporary arrays. Preserve configured spelling.
- **Conventional URLs** (`a2f4aa3`). Reuse the already computed action base.
  The request matcher retains its canonical segment check.

### Language negotiation

Seven process medians per case, in µs. The header-only version separates the
benefit of the parser from the subsequent locale changes.

| Preference | Baseline | Headers only | With locale changes |
| --- | ---: | ---: | ---: |
| Missing | 0.38 | 0.38 | 0.29 |
| One | 1.83 | 1.75 | 1.46 |
| Weighted | 5.96 | 4.04 | 3.54 |
| Regional | 3.21 | 2.50 | 2.00 |
| Wildcard and refusals | 4.79 | 3.79 | 3.29 |
| Unsupported | 2.92 | 2.29 | 2.25 |
| Route imposed | 0.63 | 0.63 | 0.25 |
| Middleware imposed | 0.67 | 0.67 | 0.29 |

In the eight-workload profile, 1,812 calls to `best()` led to 1,812 calls
to `qualityFor()` and 10,872 range comparisons in total. The latter traversal
enforces specificity and explicit refusals. Range matching took 0.79 ms of
7.35 ms in resolution. Storing a second normalized string per entry or
rewriting negotiation for this distribution would add complexity.

### URL generation

The probe alternates English and French mounts, encoded arguments and
queries. The mixed list cycles through two controllers and three actions.
Rows show µs per list over seven processes, changing only suffix handling.

| Links | Named | Conventional | Mixed |
| ---: | ---: | ---: | ---: |
| 1 | 1.25 → 1.25 | 1.79 → 1.67 | 1.25 → 1.25 |
| 10 | 12.13 → 12.29 | 17.67 → 16.13 | 14.75 → 14.00 |
| 50 | 60.79 → 61.71 | 88.33 → 81.17 | 74.42 → 72.00 |
| 200 | 245.71 → 245.50 | 360.00 → 329.83 | 295.25 → 295.96 |

With 21 iterations plus warmup, suffix stripping fell from 17,182 to
9,526 calls. Module ownership and action spelling are application invariants.
The selected locale is usually fixed per render but callers may override it.
For 17,226 URLs, module identification took 0.54 ms in `moduleOf()` and
qualified name splitting took 0.76 ms. Named lookup took 0.45 ms, locale
selection 0.88 ms, mount construction 1.81 ms and final assembly 4.40 ms.
Arguments, percent encoding, query strings and trailing slashes depend on the
individual URL. A separate 11-iteration `--all-internals` trace showed 10,393
reflection method constructions across 5,196 conventional URLs (0.30 ms
self) and 9,396 query builds (0.34 ms self). Investigate large route tables
separately before adding any index. No generated URL cache was added.

## Request construction remains unchanged

Median µs over seven processes with 501 calls each, using PSR-17 factories:

| GET | Query GET | JSON POST | Form POST | Multipart | Browser GET |
| ---: | ---: | ---: | ---: | ---: | ---: |
| 3.38 | 3.58 | 3.96 | 3.92 | 18.67 | 9.83 |

The browser request has 13 headers, cookies and additional server fields.
Multipart opens a fixture file for the upload. JSON opens a small data URI.
Form fields are already parsed by the simulated SAPI. These cases measure
request creation only.

Across 1,812 builds, Kaly spent 1.78 ms extracting headers and 1.37 ms
assembling and validating URIs. Nyholm spent 1.53 ms creating URIs,
2.72 ms creating requests and 2.09 ms applying 6,342 headers. The 2,114
stream factory calls including uploads took 5.56 ms. Each of the cookie,
query and upload setters allocated 463,872 cumulative bytes, even though
most collections were empty. Their combined self time was only 0.28 ms.
Skipping those setters would assume factory defaults. Retain the PSR-17
boundary, input validation, stream creation and authorization handling.

## Zendtop attribution

Zendtop 0.2.0, 301 text cycles after one cold request. Use the subtree
under `Kaly\Benchmarks\cycle`. Exclusive times are in µs across the run.
Allocation counts are cumulative bytes including children, so rows overlap.
The raw profile rows store calls, self and inclusive nanoseconds, then self
and inclusive allocated bytes.

| Method | Calls before → after | Self µs | Allocations B |
| --- | ---: | ---: | ---: |
| MediaType::splitOn | 903 → 903 | 298 → 65 | 252840 → 243208 |
| ConventionResolver::isOwnedAction | 1204 → 1204 | 212 → 32 | 115584 → 0 |
| ActionSignature::isAdmissible | 1204 → 602 | 85 → 46 | 0 → 0 |
| Locale::isValid | 301 → 301 | 25 → 23 | 137256 → 0 |
| App::run | 301 → 301 | 90 → 84 | 7536920 → 7286488 |

Locale resolution consumed 10.6%, 8.7% and 7.2% of profiled text cycles
at baseline, after header splitting and finally. Three paired profiler
checks raised the median text cycle from 25.71 to 34.83 µs at baseline
and 23.54 to 32.75 µs on the candidate. All performance comparisons above
use separate unprofiled runs. No timing threshold is enforced in CI.
