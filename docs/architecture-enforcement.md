---
layout: default
title: Architecture that is actually enforced
nav_order: 30
---
# Architecture that is actually enforced

Kaly does not treat architecture as one mechanism. Four kinds of guarantee complement each other:

| Layer | What it owns | Examples |
|---|---|---|
| PHP | What the language makes impossible or unavoidable | visibility, `final`, types, `readonly`, constructors |
| Mago | Native semantic analysis and repository-wide architecture policy | type errors, exhaustive `match`, unused results, Guard perimeter and structural rules |
| [kaly-mago](https://github.com/lekoala/kaly-mago) | Declaration-owned contracts that PHP and Mago do not express natively | `RestrictedTo`, `TestOnly`, `Sealed` |
| [kaly-tests](https://github.com/lekoala/kaly-tests) | Executable behavior and regressions | HTTP workflows, persistence isolation, transactional side effects |

No layer replaces the others. A type can be valid PHP, respect every namespace boundary, pass every architectural contract, and still persist only half of a business operation; that last property needs a test. Conversely, a test can pass while an application service starts depending on a test double or bypasses an internal lifecycle method; static contracts catch that before execution.

## Four different questions

Kaly's API boundary review separates questions that are often all hidden behind `public`:

| Question | Meaning | Mechanism |
|---|---|---|
| PHP visibility | Can this symbol technically be reached? | `public`, `protected`, `private` |
| API stability | Does a release promise this signature? | [versioning policy](versioning.md) and `php tools/public-api.php` |
| Right of use | Which declarations may reference it? | `RestrictedTo`, `TestOnly`, Guard perimeter |
| Right of extension | Which declarations may extend or implement it? | `final`, native inheritance analysis, `Sealed` |

A public method can therefore be unstable internal plumbing, a stable method can be reserved to one collaborator, and a non-final class can still be closed to application inheritance. These are different facts and should not be approximated by visibility alone.

## Contracts shipped with Kaly

The library only declares contracts where the boundary already exists in the design; it does not use them as a catalogue of every possible feature.

| Boundary | Contract | Reason |
|---|---|---|
| `HttpContext` / `HttpCycle` | `#[Sealed(HttpCycle::class)]` | `HttpContext` is the application-facing request state. `HttpCycle` is the only framework specialization allowed to pilot it. Application specialization is not an extension point. |
| `Kaly\Ex` | `#[Sealed(HttpException::class, RouteGenerationException::class, ArgsInputException::class)]` | `Ex` is the framework error marker. Applications extend `RuntimeException`, `DomainException` or `HttpException` instead of deriving from the marker directly. |
| `Registry::lock()` | `#[RestrictedTo(App::class)]` | locking the middleware registry is part of application boot, not a middleware or runner operation |
| `HttpCycle::commit()` / `closeSession()` | `#[RestrictedTo(Kernel::class)]` | response commit and session release are owned by the kernel lifecycle |
| `Kaly\Test\*` | `#[TestOnly]` | the test client, test response, memory session provider, predefined handler and recording task dispatcher are test tooling, not production runtime services |

`ModuleConfig` remains the application-facing module configuration contract while concrete `Module` is internal loading machinery. `RouterInterface` remains the consumption surface and `ResolverInterface` remains intentionally open: neither is closed by a contract, because applications are supposed to implement custom resolvers.

`NotFoundException` and `ForbiddenException` remain open semantic bases: an application-specific 404 or 403 extends them to inherit the status, the empty body and catches on the family. Extending `HttpException` directly remains the path for another status or a custom response body.

## Why these are not duplicates of Guard

Guard remains the right tool for repository-owned dependency direction. Kaly's `mago.toml` still uses it to keep production layers away from `Kaly\Test` and to preserve the downward layer order.

The attributes answer a different distribution problem: they travel with the package declaration. A consumer application that enables kaly-mago architectural analysis receives the boundary even though it does not copy Kaly's internal Guard policy. Guard is the local policy; the attribute is the portable declaration.

For those declarations to be visible, Mago must read the package sources. Consumers should expose them through `[source]`, normally with `includes = ["vendor"]` or a narrower targeted vendor entry.

This is also why `Kaly\Test` is explicitly categorized as test-support in Kaly's own worker. `TestOnly` does not authorize a caller merely because that caller also carries the attribute: authorization is path-based. `TestClient` may reference `TestResponse` because both belong to the shipped test-support source, while a production service in an application may not reference either one.

A consumer that exposes Kaly's vendor sources to Mago must apply the same explicit boundary, for example by classifying `vendor/lekoala/kaly/src/Test/` as test-support. Without that classification, references inside the shipped test toolkit are intentionally treated like any other foreign caller; `TestOnly` never guesses test support from a class name or attribute.

`Sealed` is used rather than native `@inheritors` because the intended guarantee is stricter than "no unauthorized concrete class eventually appears". Each sealed boundary names its allowed direct framework specializations; unauthorized intermediate branches are not part of the design either. Where a looser inheritance permission is enough, native `@inheritors` remains the simpler choice.

## Activation and validation loop

The base `mago.toml` registers the extension worker without architectural analysis, so the normal lint and analyzer loop has no architectural-contract overhead. `mago-architecture.toml` extends the base configuration and starts the same worker with `--architecture`:

```bash
vendor/bin/mago lint --minimum-report-level warning src tests demos bin/kaly
vendor/bin/mago analyze tests/TypeInference/Mago
vendor/bin/mago --config mago-architecture.toml analyze \
  --retain-code kaly/restricted-access \
  --retain-code kaly/test-only-access \
  --retain-code kaly/sealed-violation \
  --retain-code kaly/invalid-contract
```

The `--retain-code` options isolate the contract diagnostics because Kaly does not yet treat every native analyzer diagnostic on the whole codebase as blocking. They are reporting filters, not a claim that the rest of the analyzer output is irrelevant. CI runs this command; the quick loop remains the direct lint, Guard, type-inference, PHPStan and API-snapshot checks.

The public API snapshot is still required:

```bash
php tools/public-api.php
```

Usage and inheritance contracts do not detect signature drift. Renaming a parameter, widening a type or removing a method remains a release-compatibility question owned by the snapshot and the versioning policy.

## Mutation proofs

The following temporary regressions were introduced in one probe file, verified, then removed:

| Introduced regression | Detected as |
|---|---|
| directly extend `HttpContext` outside `HttpCycle` | `kaly/sealed-violation` |
| call `Registry::lock()` outside `App` | `kaly/restricted-access` |
| call `HttpCycle::closeSession()` outside `Kernel` | `kaly/restricted-access` |
| reference `MemorySessionProvider` from production code | `kaly/test-only-access` |

These proofs check the mechanism, not just the documentation. They do not replace the unit and integration tests that verify the runtime lifecycle itself.

## Behavior still belongs to tests

The demo application shows the division of labor on real workflows rather than invented examples:

- its [static analysis guide](https://github.com/lekoala/kaly-demo-app/blob/main/docs/static-analysis.md) records the native options it adopted and rejected;
- its [portable architecture configuration](https://github.com/lekoala/kaly-demo-app/blob/main/mago-architecture.toml) extends the normal Mago configuration instead of duplicating it;
- its [contact repository write primitive](https://github.com/lekoala/kaly-demo-app/blob/main/modules/Docs/src/Contact/ContactMessageRepository.php) is restricted to the transactional use case;
- its [recording mailer](https://github.com/lekoala/kaly-demo-app/blob/main/tests/Support/RecordingMailer.php) is test-only;
- its [contact workflow test](https://github.com/lekoala/kaly-demo-app/blob/main/tests/Docs/Contact.test.php) proves that the message insert and acknowledgement task dispatch share one transaction.

That last property is deliberately not a static contract. kaly-tests executes the behavior; PHP, Mago and kaly-mago reduce the space of implementations that can even reach it incorrectly.
