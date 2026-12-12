---
layout: default
title: Contextual access resolution note
nav_exclude: true
---
# Contextual access resolution note

This note records the conclusion of the contextual access experiment that led
to the recipe in [Auth](../auth.md#contextual-permissions-and-acting-contexts).
It is a design record, not a framework feature proposal.

## Question

Can an application model organization, tenant, project, shop or partner
installation access with the existing Kaly primitives, without a voter system,
policy registry, generic action-argument autowiring, or a mutable application
bag inside `HttpContext`?

The answer is yes for the common case. The retained pattern is application
code:

1. reload identity and global capabilities for each request;
2. resolve the actor's relation to the acting context;
3. require one typed contextual permission in the same operation;
4. return an immutable access context value;
5. keep resource state and ownership in explicit policies;
6. derive read scopes from the same permission-aware relation source;
7. re-load the relation before sensitive mutations.

## Compared resolution styles

The experiment implemented the same paginated list, individual read, mutation,
organization settings and capabilities view model through four HTTP resolution
styles.

| Style | Controller code | Extra resolution infrastructure | Observed result |
|---|---:|---:|---|
| Explicit resolution in each action | 121 LOC | none | Very clear data flow, but the same five-line resolution block was repeated in every organization action |
| Application controller helper | 99 + 37 LOC | one helper | Best balance: one explicit line per action and resolution+authorization remained one operation |
| Middleware-transmitted object | 110 LOC | 88 LOC | Clean actions, but hidden PSR attribute coupling, positional route-parameter fragility and one middleware class per permission |
| Targeted action argument | 91 LOC | 137 LOC | Cleanest actions, but routing had to know about authorization and the experiment needed a custom resolver |

The number of reads did not depend on the resolution style. Read and
capabilities actions used one relation read. A sensitive mutation used two:
the initial HTTP snapshot plus a fresh verification immediately before the
write. Cross-organization pagination used one permission-aware relation query
plus one document query, not one permission check per document.

## Decision

The explicit form is acceptable when an action is exceptional. The controller
helper is the recommended conventional form when several actions share the
same acting context:

```php
$context = $this->organizationAccess(
    $organizationId,
    OrganizationPermission::Settings,
);
```

This single operation is important: separating "may the actor use this
organization?" from "load the relation that proves it" encourages callers to
perform one half without the other. Returning the validated context makes the
correct path the shortest path. "Validated" describes that construction path,
not an intrinsic proof carried by the type: trusted PHP code can always call a
public constructor, so authorization contexts must never be built from client
input.

No new Kaly primitive is justified by the experiment. `PermissionSet` remains
unchanged, `HttpContext` remains closed, and Kaly does not need voters, a
policy registry, a DSL, wildcard permissions or generalized action-argument
autowiring.

The broader conclusion is consistency of authorization decisions, not
uniformity of their invocation mechanism. A rule should have one authoritative
implementation, while guards, controllers, use cases, jobs and read scopes may
consume it through contracts adapted to their responsibilities. A generic port,
registry or dispatch mechanism is not justified merely to make those calls
look alike.

## Why middleware transmission was not retained

A middleware can reject a request, but it has no first-class channel through
which an application object reaches the controller. The experiment could only
use a typed PSR-7 attribute. That made the controller depend on invisible
middleware wiring, turned a missing middleware into a runtime failure rather
than a visible composition error, and encouraged middleware implementations
to know which route parameter position contained the organization id.

Using PSR-7 attributes this way also conflicts with Kaly's `HttpContext`
design: framework request state is typed and closed, while application state
belongs in application services. The middleware approach therefore reduced
action noise at the cost of less explicit composition.

## Why targeted action arguments were not retained

Object-typed action arguments are intentionally refused by the explicit route
table today: table actions receive route scalars plus one trailing input. A
custom resolver can bypass that restriction because it constructs the final
route object itself, but doing so moves authorization into route matching and
requires application code to duplicate or replace ordinary route declaration.

The experiment did reveal a narrow framework limitation: there is no generic
extension point after route middlewares and before dispatch that can replace
one explicitly declared action argument. Such a hook would be independent of
authentication and could support organizations, tenants, projects, shops or
partner installations. It is documented here as a possible future extension,
not implemented: the helper pattern is small, explicit and testable, so the
current evidence does not justify a public abstraction.

## Authorization model corrections

The experiment also exposed two application-model requirements that are easy
to miss:

- a catalog operation for one organization must require an authorized context,
  not merely accept an organization id supplied by the caller;
- transverse read scopes must filter relations by the required read capability,
  not merely by the existence of an active relation.

A member who only has `Settings` in an organization may manage settings there,
but must not receive that organization's documents in a cross-organization
document scope. Read scopes and individual resource policies must therefore
use the same permission vocabulary and relation source.

The experiment also separates rule ownership from enforcement. Centralizing a
policy does not apply it automatically: independently callable use cases must
enforce their required rules, query services must protect their data perimeter,
and UI controls remain indicative rather than a security boundary. Making the
model usable without HTTP lets the same authoritative operations serve every
caller, but that independence is not itself proof that callers cannot bypass
them.

The fixture in `tests/contextual-access-app` keeps only the retained helper
pattern and tests these constraints outside HTTP as well as through the HTTP
boundary.
