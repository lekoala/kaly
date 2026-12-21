---
layout: default
title: Property-oriented APIs note
nav_exclude: true
---
# Property-oriented APIs note

This note records the property-oriented convention used across Kaly's public
API since PHP 8.4. Stored properties remain the default, and hooks are used
sparingly outside cycle-scoped context.

## Principle

A property exposes an information; a method expresses an operation.

| Access kind | Preferred shape |
|---|---|
| Stored information | Plain property, with asymmetric visibility when only its owner may write it |
| Immutable state | `readonly` property |
| Derived value | Expression-bodied `get` hook |
| Lazy internal resource | Memoizing `get` hook over dedicated internal storage |
| Lifecycle invariant | Strict `get` hook plus a named `has*()` probe |
| Mutation, I/O or lifecycle transition | Named method |
| Parametrized calculation | Method |

The first choice is a stored property. A hook is a fallback when the property
alone cannot express the contract. There is no `set` hook: mutations keep an
explicit name so their intent and side effects stay visible.

### Naming rules

- **No property and method share a name on one class**, except fluent
  declaration builders whose public properties hold the declared state and
  whose same-named methods configure it: `RouteDefinition` exposes `name`,
  `defaults` and `priority` alongside `name()`, `defaults()` and `priority()`.
  Outside such a builder, a forgotten pair of parentheses must not turn a read
  into a fluent setter: `$app->debug()` would enable debug mode and return the
  app, not read its state.
- **A boolean question remains a method**, named `is*()` or `has*()` for
  example: `isValid()`, `isAuthenticated()`, `isBooted()`, `isDebug()`,
  `hasRoute()`. A property exposes data; it does not ask a question.
- **No compatibility aliases.** The old accessor method is removed when the
  property replaces it, so the migration stays visible in `UPGRADE.md`.

## Visibility and hooks

Use the most restrictive write visibility that works for stored state, and keep
hook storage internal. A public property with a hook is always virtual: it has
no backing storage of its own, and the value lives in an internal field.

```php
// Stored, controlled by the class hierarchy (for example a framework specialization)
public protected(set) ServerRequestInterface $request;

// Virtual lazy property: public read, dedicated internal storage
public Authentication $auth {
    get => $this->resolvedAuth ??= new Authentication();
}

// Virtual strict property: no set hook, no own storage
public Route $route {
    get => $this->resolvedRoute
        ?? throw new LogicException('Request has not been routed yet');
}
```

A virtual property with only a `get` hook is read-only for consumers, so it
needs no asymmetric set visibility. Internal fields stay private or protected
according to who pilots the cycle. PHP forbids hooks on readonly properties, so
a readonly class cannot declare a virtual hooked property: keep the internal
dependencies `private readonly` and drop the class modifier when a derived
public hook is genuinely needed.

### Hook rules

- Keep `get` hooks expression-bodied and cheap.
- Public hooked properties are virtual; storage lives in a separate internal
  field, never in the hooked property's own backing storage.
- No I/O, external mutation or lifecycle transition in a hook; use a named
  method such as `session()`.
- Internal memoization is allowed, but diagnostic code must not read a lazy
  property just to check whether it exists.
- Availability probes such as `hasRoute()` remain methods. `isset($ctx->route)`
  runs the strict hook and may throw.
- Prefer `readonly` for state that never changes after construction.

The same rule applies transitively: extracting a slow calculation into a
private method called by a one-expression hook does not make the property
cheap.

## Observability

Hooks make some generic introspection observable:

- `var_dump()` shows storage fields without invoking hooks, including the `null`
  internal fields of resources not yet materialized;
- `get_object_vars()` and `json_encode()` enumerate public properties and can
  invoke hooks, materializing lazy resources or throwing on strict invariants;
- reflective reads can invoke hooks; tests that need to assert lazy state
  inspect the internal storage field without reading the public property.

`HttpContext` is a cycle-scoped view, not a serialization DTO. Error and debug
pages must use the `has*()` probes and only read the values they need.

## Public API snapshot

Property hooks are split in the public API snapshot between the public contract
(type, accessibility, readonly/read-only shape) and the implementation detail
(stored or virtual, hooks present). A hook or storage implementation change is
visible in review because it can affect references, reflection or
serialization, but it is not automatically a public contract break when the
property signature stays compatible.
