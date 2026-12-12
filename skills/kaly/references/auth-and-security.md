# auth and security

## Authentication, session, CSRF, and CSP

Prefer Kaly's existing facilities rather than implementing these independently
inside controllers.

Authentication and authorization are separate concerns:

- authentication establishes identity;
- permissions and policies decide whether an action is allowed.

A failed authentication or login operation must not leave partially mutated
request state.

Session, authentication state, CSRF state, and CSP nonce are request-scoped.
They must not leak into subsequent or concurrent requests.

## Contextual permissions and acting contexts

For organization, tenant, project, shop or partner-installation permissions,
use application code rather than adding authorization machinery:

- keep identity, actor/context relation, typed contextual capability and
  resource policy distinct;
- use a named permission when a capability is assignable, persistable,
  revocable, composable or otherwise used as data; a typed policy method is a
  valid authorization contract and permission enums must not become a
  catalog of application operations;
- keep one authoritative implementation for each rule while letting guards,
  controllers, use cases, jobs and read scopes invoke it through contracts
  suited to their responsibilities;
- do not introduce a generic port, registry or dispatch mechanism merely to
  uniformize invocation: consistency of decisions matters, not uniformity of
  invocation mechanism;
- compose the contextual `PermissionSet` inside an immutable access-context
  value whose methods accept only the application's contextual enum;
- make relation resolution and contextual authorization one operation that
  returns the validated context when the caller needs that context; keep
  boolean methods when a simple decision is enough;
- resolve that context explicitly in the action or through a small application
  controller helper;
- do not pass it through request attributes, store it in the session, or make
  `HttpContext` a generic application-state bag;
- keep object ownership and state in explicit resource policies; ownership is
  not enforcement: independently callable use cases must apply the required
  rules, query services must protect their data perimeter, and UI controls are
  indicative rather than a security boundary;
- derive read scopes from the same permission-aware relation source and
  separate contextual pagination from transverse actor pagination;
- reload the relation and permissions immediately before sensitive mutations;
  this reduces stale decisions but does not replace transactions or concurrency
  controls;
- treat an access context as a validated carrier only when built by the
  relation-resolving service, never from client input; immutability is not
  unforgeable proof;
- choose deliberately whether cross-tenant resources produce precise `403`
  responses or uniform `404` responses that hide resource existence;
- keep the model usable without HTTP in CLI, jobs and tests; HTTP independence
  makes the same authoritative operations available everywhere but does not by
  itself prove that callers cannot bypass them.

Kaly currently has no generic post-route-middleware action-argument resolver.
Do not invent one in application code through hidden request attributes or
custom routing unless the application owner explicitly accepts that tradeoff;
the explicit/helper pattern is the documented default.

## Secrets and signatures

Signed codes, links and tokens, password hashing and third-party webhook
signatures are covered in the [toolkit](toolkit.md#secrets-and-signatures).
