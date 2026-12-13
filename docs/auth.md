---
layout: default
title: Auth
nav_order: 13
---
# Auth

Authentication is identification (who is this?), authorization is permission
(may they do this?). Kaly keeps both out of the action: the request carries
its identity, guards run in the routed band, and the use case still owns its
object-level rules.

The boundary is deliberate:

> **Kaly transports and establishes an authenticated identity. It never decides
> what a user is or how business credentials are validated.**

That means Kaly provides the current identity, the session lifecycle, the
`Authorization` parsing, a permission set, CSRF and method override — while
the application owns the user repository, credential rules, roles and domain
policies. `PasswordHasher` supplies a configurable hashing primitive; the
application chooses its policy and decides when to check a password.
Remember-me storage, JWT, OAuth and OIDC stay outside: external mechanisms
all converge on the same `Authentication`.

## Password hashing

Inject `Kaly\Auth\PasswordHasher` into the application service that creates
users, the login controller and fixture seeders. It is a concrete, stateless
policy with three operations:

```php
use Kaly\Auth\PasswordHasher;

$passwords = new PasswordHasher(); // PASSWORD_DEFAULT, PHP's default options
$hash = $passwords->hash('secret');
$passwords->verify('secret', $hash); // true
$passwords->needsRehash($hash);      // false under the same policy
```

The default policy resolves through constructor autowiring. To choose another
policy, declare it in the application's composition root:

```php
use Kaly\Auth\PasswordHasher;
use Kaly\Di\Definitions;

$app->configure(static function (Definitions $di): void {
    $di->instance(PasswordHasher::class, new PasswordHasher(PASSWORD_BCRYPT, ['cost' => 12]));
});
```

Choose the algorithm and options for your application's deployment. This class
delegates to PHP's native password functions, including their validation and
exceptions; invalid configuration is exposed when used. `verify()` reads the
algorithm and options stored in the hash, so changing the configured policy
still allows existing passwords to be verified. `needsRehash()` compares that
metadata against the current policy. Password arguments are marked
`SensitiveParameter` to redact them from exception traces.

At registration or administrator creation, hash before persistence and pass
the hash to the repository. The seeder accepts a hash rather than choosing its
own cryptographic cost:

```php
$users->create(
    email: $input->email,
    passwordHash: $passwords->hash($input->password),
);

$initializer->seedAdministrator(
    email: 'admin@example.test',
    passwordHash: $passwords->hash($administratorPassword),
);
```

`Users`, input objects and the initializer in these recipes are application
types. They own validation, persistence and account rules. Hashing fixtures
uses the same dependency with a cheaper policy; see [Testing](testing.md#password-fixtures).

## Current identity

`HttpContext::auth()` is the single access point. It is request-scoped and
worker-safe, like the route, the locale and the session:

```php
$auth = $ctx->auth();

$auth->isAuthenticated();
$auth->principal();            // object, throws when anonymous
$auth->principalAs(User::class);
$auth->allows(Permission::AdminAccess);
```

The principal is any application object — `User`, `Admin`, `ApiClient` — never
a framework `UserInterface`. A public page reads it optionally, a guard
requires it explicitly. There is deliberately no `User $user` injection in
controllers: whether a page has a user is answered by `$ctx->auth()`, not by
the container. See [Http context](http-context.md).

## Permissions

A successful authentication establishes a principal **plus its capabilities**:

```php
$auth->authenticate($user, [Permission::AdminAccess, 'users.read']);
```

`Kaly\Auth\PermissionSet` is intentionally closed: `allows()`, `any()`,
`all()`. No roles, wildcards, inheritance or denies. Permissions accept
strings or string-backed enums and are reloaded on every request, never stored
in the session — a revoked permission applies to the very next request. An
empty permission is refused wherever it appears, when the set is built as well
as when it is asked about: `''` names nothing, so it is a caller bug rather
than a permission.

A permission opens the door of a use case; it is not the business rule:

```php
if (!$auth->allows(Permission::OrdersWrite)) {
    throw new ForbiddenException();
}
// ...then the use case still checks ownership and state
```

Object-level rules ("may this clerk edit that order?") belong to the
use case or domain policy; that placement lets CLI and internal callers
share the same enforcement path.

## Session login and logout

The session keeps a **reference** to the identity (usually the user id), never
the principal object. `Kaly\Auth\SessionAuthentication` owns that lifecycle
and nothing else — it depends on the session and the authentication, never on
the whole context:

```php
$sessionAuth->login(
    $ctx->session(),
    $ctx->auth(),
    (string) $user->id,
    $user,
    $permissions,
);

$id = $sessionAuth->identifier($ctx->session()); // ?string

$sessionAuth->logout($ctx->session(), $ctx->auth());
```

Login regenerates the session id before writing (fixation protection).
Logout removes the authentication reference and the CSRF secret, while
preserving unrelated session data such as flash messages, carts and wizards;
it then clears the identity and regenerates the id. Because both transitions
drop the secret, a token issued under the previous identity stops validating.
Destroying the whole session stays an explicit application choice.

Restoring the user on each request is a small application middleware, because
only the application can load its users:

```php
final class ResolveUser implements MiddlewareInterface
{
    public function __construct(
        private Users $users,
        private SessionAuthentication $sessionAuth,
    ) {}

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        $ctx = HttpContext::from($request);
        $id = $this->sessionAuth->identifier($ctx->session());

        if ($id !== null) {
            $identity = $this->users->authenticationIdentity($id);

            if ($identity !== null) {
                $ctx->auth()->authenticate($identity->principal, $identity->permissions);
            }
        }

        return $handler->handle($request);
    }
}
```

`ResolveUser` identifies, it protects nothing: public pages keep working for
visitors while knowing the connected user. Reading the identifier without a
session cookie does not open storage or issue a cookie, so it can run globally
when public pages need to display the connected user. Otherwise, attach it only
to the scopes that need identity restoration. Protection is a second, separate
step — and its failure mode is the application's choice (HTML redirects to
the login, an API answers 401):

```php
if (!$ctx->auth()->isAuthenticated()) {
    throw new RedirectException($ctx->url('admin:login'));
}

if (!$ctx->auth()->allows(Permission::AdminAccess)) {
    throw new ForbiddenException();
}
```

Kaly ships no `RequireAuthenticated`: eight lines of application middleware
express redirect-vs-401 better than any configuration.

## Access policy recipe

Three layers, three owners:

```text
Authentication      = who is here + capabilities
Application guard   = HTTP access policy
Use case / domain   = business rule on the resource
```

`Authentication` stays a state-and-reading primitive: it never decides what
an anonymous request deserves. That policy lives in an application guard,
where "what if anonymous?" has exactly one answer per app — a web app
redirects, an API throws a Bearer 401, another app may answer otherwise:

```php
final class AdminGuard
{
    public function check(HttpContext $ctx): void
    {
        $auth = $ctx->auth();

        if (!$auth->isAuthenticated()) {
            throw new RedirectException(
                $ctx->url('admin:login'),
            );
        }

        if (!$auth->allows(Permission::AdminAccess)) {
            throw new ForbiddenException();
        }
    }
}
```

The guard stays stateless — the request context is special to controllers
and must never be captured in a shared service, where it would go stale
across requests. The middleware then stays almost declarative:

```php
$this->guard->check(HttpContext::from($request));

return $handler->handle($request);
```

Kaly will not grow `denyAccessUnlessGranted()` and family: the guard you can
read is the whole abstraction.

A login controller receives the repository, hashing policy and session
lifecycle through its constructor, verifies credentials, then redirects (303).
The example assumes that `Users::authenticationIdentity()` reloads the current
principal and permissions, as in `ResolveUser` above:

```php
final class LoginController extends AbstractController
{
    public function __construct(
        ServerRequestInterface $request,
        private Users $users,
        private PasswordHasher $passwords,
        private SessionAuthentication $sessionAuth,
    ) {
        parent::__construct($request);
    }

    public function post(LoginInput $input): never
    {
        $user = $this->users->findByEmail($input->email);

        if ($user === null || !$this->passwords->verify($input->password, $user->passwordHash)) {
            $this->invalidCredentials();
        }

        if ($this->passwords->needsRehash($user->passwordHash)) {
            $replacement = $this->passwords->hash($input->password);
            if (!$this->users->replacePasswordHash($user->id, $user->passwordHash, $replacement)) {
                $this->invalidCredentials();
            }
        }

        $identity = $this->users->authenticationIdentity((string) $user->id);
        if ($identity === null) {
            $this->invalidCredentials();
        }

        $ctx = $this->ctx();
        $this->sessionAuth->login(
            $ctx->session(),
            $ctx->auth(),
            (string) $user->id,
            $identity->principal,
            $identity->permissions,
        );

        $this->redirectToRoute('admin:dashboard');
    }

    private function invalidCredentials(): never
    {
        $validator = new Validator();
        $validator->add(new Violation(
            field: null,
            code: 'invalid_credentials',
            messageId: 'invalid_credentials',
            fallback: 'Invalid credentials',
            domain: 'auth',
        ));
        throw new ValidationException($validator->result());
    }
}
```

`Users::replacePasswordHash($id, $expectedHash, $replacement)` is an
application repository operation: update only when the stored hash still
equals `$expectedHash`, and return whether the update succeeded. This prevents
an opportunistic rehash from overwriting a concurrent password change. The
example refuses the login when that comparison fails; retrying authentication
is another application policy. Rehash only after successful verification.

The complete cycle is: hash at creation, load and verify at login, optionally
rehash, call `SessionAuthentication::login()`, then reload the principal and
permissions through `ResolveUser` on each subsequent request. Password checking
does not establish an identity by itself, so OAuth, passkeys and SSO can use the
same session lifecycle without involving `PasswordHasher`.

When the password is only the first step, the login branches into a
pending challenge instead of calling `login()` right away: the session
stays anonymous until every requirement is satisfied. That flow —
including the anonymous-session, cleanup, anti-replay and enrollment
rules — lives under [Second factors](two-factor.md).

## Contextual permissions and acting contexts

Some permissions belong neither to the actor globally nor to one resource
directly. They belong to an **acting context**: the selected organization,
tenant, project, shop or partner installation. Keep the four concepts distinct:

```text
identity   = who is acting
relation   = how the actor belongs to the acting context
capability = what that relation allows there
policy     = whether the operation is valid for this resource now
```

Kaly does not model relations or acting contexts. They are application domain
concepts, and the existing primitives are enough: `Authentication` carries the
request identity and global capabilities, while the application composes a
contextual `PermissionSet` from the actor/context relation. Do not add voters,
a policy registry, wildcard permissions, an authorization DSL or a generic
dispatch port whose only purpose is uniform invocation.

One rule should have one authoritative implementation, not one mandatory
invocation mechanism. Guards, controllers, use cases, jobs and read scopes may
consume it through contracts adapted to their responsibilities: the objective
is consistency of authorization decisions, not uniformity of their invocation
mechanism.

### Choose permissions for data, methods for behavior

A named permission is useful when a capability is data: it can be assigned to
a relation, persisted, revoked, composed in a set, carried between layers or
otherwise consumed as data.

`OrganizationPermission::Settings` is such a capability.

A business rule does not need a permission identifier merely because it answers
an authorization question. A typed method such as
`DocumentPolicy::requireEdit($context, $document)` is already an authorization
contract; use a boolean method such as `canEdit()` when the caller only needs a
decision. Do not turn permission enums into a catalog of every application
operation.

### Type the vocabularies

Use separate enums for global and contextual permissions even when both are
accepted by `PermissionSet`:

```php
enum GlobalPermission: string
{
    case AdminAccess = 'admin.access';
}

enum OrganizationPermission: string
{
    case Read = 'organization.read';
    case Write = 'organization.write';
    case Settings = 'organization.settings';
}
```

Wrap the closed `PermissionSet` in an application value whose methods only
accept the contextual enum. That prevents a global capability and a contextual
capability with similar names from being compared accidentally:

```php
final readonly class OrganizationAccessContext
{
    public function __construct(
        public UserId $actorId,
        public OrganizationId $organizationId,
        private PermissionSet $permissions,
    ) {}

    public function allows(OrganizationPermission $permission): bool
    {
        return $this->permissions->allows($permission);
    }

    public function require(OrganizationPermission $permission): void
    {
        if (!$this->allows($permission)) {
            throw AccessDeniedException::permission($permission);
        }
    }
}
```

`AccessDeniedException` is an application exception, not an HTTP exception.
Map it to 403, a redirect or a CLI failure at the relevant boundary.

An immutable context is not an unforgeable proof. PHP cannot prevent trusted
application code — or a test — from calling the constructor with arbitrary
permissions. Treat the object as a validated carrier only when it was built by
the service responsible for resolving the relation, never from client-provided
data. Accepting an `OrganizationAccessContext` parameter does not authorize an
operation by itself; the authorization decision comes from how that context was
produced and, for sensitive mutations, from the fresh recheck described below.

### Resolve and authorize in one operation

A relation lookup and its permission check should not drift apart. When
authorization resolves a relation that the application will use afterwards,
prefer one operation that resolves, authorizes and returns the context over a
boolean followed by a second resolution. Keep boolean methods for callers that
only need a decision:

```php
final readonly class OrganizationAccess
{
    public function __construct(
        private Memberships $memberships,
    ) {}

    public function require(
        UserId $actorId,
        OrganizationId $organizationId,
        OrganizationPermission $permission,
    ): OrganizationAccessContext {
        $permissions = $this->memberships->permissionsFor($actorId, $organizationId);

        if ($permissions === null) {
            throw AccessDeniedException::missingRelation();
        }

        $context = new OrganizationAccessContext($actorId, $organizationId, $permissions);
        $context->require($permission);

        return $context;
    }
}
```

In an HTTP controller, resolve it explicitly or through a small application
controller helper. The helper is not framework machinery: it is visible
application code and can be tested like any other method.

```php
abstract class ApplicationController extends AbstractController
{
    protected function organizationAccess(
        string $organizationId,
        OrganizationPermission $permission,
    ): OrganizationAccessContext {
        return $this->access->require(
            $this->actorId(),
            new OrganizationId($organizationId),
            $permission,
        );
    }
}

final class OrganizationController extends ApplicationController
{
    public function settings(string $organizationId): array
    {
        $context = $this->organizationAccess(
            $organizationId,
            OrganizationPermission::Settings,
        );

        // Render or mutate through the validated context.
    }
}
```

Prefer explicit resolution for an exceptional action and the helper when
several actions share the same acting context. Do not transmit the object
through a request attribute: that hides required wiring from the controller
and makes an omitted middleware fail at runtime. Kaly also has no generic
post-route-middleware action-argument resolver; that limitation is recorded
in the [design note](design/contextual-access-resolution.md), but the helper
pattern is small enough that no framework primitive is currently justified.

### Keep resource policies explicit

A contextual capability opens the use case; it does not prove that a document
belongs to the selected organization or that its state allows the operation:

```php
$context = $this->organizationAccess($organizationId, OrganizationPermission::Write);
$document = $this->documents->find(new DocumentId($documentId)) ?? throw new NotFoundException();

$this->documentPolicy->requireEdit($context, $document);
```

The canonical cross-tenant test is important: write access in organization A
plus a document from organization B and a URL naming organization A must be
refused. The policy compares the resource owner with the access context; it
does not re-check the permission service.

The policy owns the authoritative implementation of the object-level rule, but
centralizing that rule does not enforce it by itself. Every independently
callable use case that needs the rule must apply it, and query services must
protect the perimeter of the data they return. UI controls may hide or disable
an action, but they are indicative and never a security boundary.

Whether that refusal is a 403 or a 404 is an application HTTP policy. A 403
clearly says "authenticated but not allowed", but lets a caller distinguish a
foreign existing resource from a nonexistent one. A uniform 404 hides resource
existence at the cost of a less precise response. Kaly does not choose between
the two; choose one policy deliberately per API or application and test it
consistently.

### Make read scopes permission-aware

Read scopes belong in repositories or query services and must derive from the
same relation source as individual access checks. They must also use the same
permission vocabulary: an active relation with only `Settings` must not make
documents visible in a read scope.

Expose distinct operations for contextual and transverse reads:

```php
final readonly class DocumentCatalog
{
    public function paginateInContext(
        OrganizationAccessContext $context,
        int $page,
        int $pageSize,
    ): Page {
        $context->require(OrganizationPermission::Read);

        return $this->documents->paginateForOrganizations(
            [$context->organizationId],
            $page,
            $pageSize,
        );
    }

    public function paginateForActor(UserId $actorId, int $page, int $pageSize): Page
    {
        $organizationIds = $this->memberships->organizationIdsWith(
            $actorId,
            OrganizationPermission::Read,
        );

        return $this->documents->paginateForOrganizations($organizationIds, $page, $pageSize);
    }
}
```

Do not accept an unchecked organization id in the transverse operation, and do
not check access one resource at a time after loading a page. The scope is one
relation query plus one resource query. Individual policies still apply when
reading or mutating a single resource.

### Recheck freshness for sensitive mutations

The context received by an HTTP action is a snapshot of the relation at
resolution time. Do not serialize it in a session or reuse it in a later job.
A sensitive mutation reloads the relation immediately before writing:

```php
final readonly class RenameDocument
{
    public function rename(
        OrganizationAccessContext $snapshot,
        Document $document,
        string $title,
    ): void {
        $current = $this->access->require(
            $snapshot->actorId,
            $snapshot->organizationId,
            OrganizationPermission::Write,
        );

        $this->policy->requireEdit($current, $document);
        $this->documents->rename($document->id, $title);
    }
}
```

This covers both removal of the relation and revocation of one capability
while the relation still exists. A denied mutation must have no effect.

Rechecking permissions immediately before a mutation reduces stale
authorization decisions but does not guarantee atomicity. Applications must use
appropriate transactional and concurrency controls when authorization or
resource state can change concurrently.

### Use the same model outside HTTP

Nothing in `OrganizationAccess`, `OrganizationAccessContext`, policies or
read scopes depends on PSR-7 or `HttpContext`. CLI commands, jobs and tests
construct the actor and organization ids directly and call the same service:

```php
$context = $access->require($actorId, $organizationId, OrganizationPermission::Write);
$rename->rename($context, $document, 'New title');
```

The HTTP layer only supplies the current identity, route values and exception
translation. HTTP independence makes the same authoritative operations
available to every caller; it is not, by itself, proof that object-level rules
cannot be bypassed. Enforcement comes from use cases and query services
applying those operations at their own boundary.

## Module middleware

Identification and protection compose through the module topology. A module
declares the middlewares every route it resolves carries:

```php
return static function (ModuleConfig $module): void {
    $module
        ->mount('admin')
        ->middleware(ResolveUser::class)
        ->middleware(RequireAdmin::class);
};
```

Scope middlewares merge in front of the route and group middlewares
(each runs once), and they cover the module claims and convention as well —
a custom resolver cannot forget the guard. There is no `except()` mechanism:
the login page lives outside the guarded scope instead of being carved out
of it:

```text
Public/Auth scope:  ResolveUser → Csrf
                    ├── GET  /login
                    └── POST /login

Admin scope:        ResolveUser → Csrf → RequireAdmin
                    └── /admin/*
```

The login page resolves the identity like any public page — the header can
still show who is connected — but asks for no permission. The topology tells
the security story. See [Modules](modules.md) and [Routing](routing.md).

## HTTP credentials

`Kaly\Http\Authorization` parses the `Authorization` header once, so nobody
does it by hand: lowercase scheme, strict Base64 Basic split on the first
colon, opaque Bearer token. Validating the credential stays applicative —
a Bearer middleware loads its principal and calls
`$ctx->auth()->authenticate($apiClient)` on every request, with no session.

A missing or invalid credential is a `401` with a mandatory challenge:

```php
throw new UnauthorizedException('Bearer');
throw new UnauthorizedException('Basic realm="Staging"');
```

401 means "authenticate", 403 means "authenticated but forbidden".

For staging areas, `Kaly\Auth\Middleware\BasicAccessMiddleware` is a pure
HTTP gate: it checks Basic credentials and continues, or answers 401 with a
challenge built from its realm. It never establishes an application identity,
and it refuses at construction what could never produce a valid request or a
valid header: an empty username, an empty password, or a realm carrying
characters that cannot appear in an HTTP header. Both credentials are compared
on every request, so a valid username is not distinguishable from an invalid
one by response time. An empty realm and a realm containing HTAB stay valid.
Basic auth belongs behind HTTPS:

```php
new BasicAccessMiddleware(username: 'stage', password: 's3cret', realm: 'Staging')
```

A browser replays cached Basic credentials automatically, so a Basic-protected
UI that submits state-changing requests needs CSRF just like a
cookie-authenticated form; an explicit API client does not. See
[Security](security.md).

## CSRF

State-changing requests authenticated by a browser cookie need CSRF
protection. It is documented under [Security](security.md): the `Csrf`
session primitive, `CsrfMiddleware` (login-CSRF included, without requiring
authentication), and the reserved `csrf` template variable next to `auth`:

{% raw %}
```twig
{% if auth.isAuthenticated %}
    Hello {{ auth.principal.name }}
{% endif %}
```
{% endraw %}

Bearer APIs carry no automatic credential, so they mount no CSRF middleware;
a cookie-authenticated SPA does.

## Method override

HTML forms only send GET and POST. `MethodOverrideMiddleware` tunnels a POST
submission to `PUT`, `PATCH` or `DELETE` before routing, so resolvers, guards
and CSRF all see the effective method. It is opt-in and disabled by default:

```php
$app->middleware()->incoming(MethodOverrideMiddleware::class);
```

{% raw %}
```html
<form method="post" action="...">
    <input type="hidden" name="_method" value="DELETE">
    <input type="hidden" name="_csrf" value="{{ csrf.token }}">
</form>
```
{% endraw %}

Only real POST requests are overridable; the `_method` field is read from
true HTML submissions (never JSON — JSON clients use the
`X-HTTP-Method-Override` header, or better the real method). Two conflicting
targets, or a target outside the whitelist, is a 400
(`InvalidMethodOverrideException`).

CSRF sees the overridden method: `POST` with `_method=DELETE` still requires
a valid token.
