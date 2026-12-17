# views and i18n

## Views

A controller can return a view such as:

```php
return View::of('appointment', ['appointment' => $appointment]);
```

An unnamespaced view belongs to the module that owns the route
(`@booking/appointment` here) when the renderer can locate templates; a missing
module template is an error rather than a silent root fallback. Use an explicit
namespace for another module: `View::of('@booking/appointment')`. Application
error views stay application-level and do not use this module-first inference.
When `lekoala/kaly-tpl` is installed, Kaly binds it as the default renderer
unless the application binds `RendererInterface` explicitly. The default renderer
consumes the container's lazy `Kaly\Tpl\ViewEngine` service. Customize that service
with `$di->callback(ViewEngine::class, ...)`, or replace its definition when construction
must change; do not hide a manually constructed engine inside a private renderer binding.

The `RendererInterface` required through `lekoala/kaly-contracts` `^1.2` has a
single method:

```php
render(string $template, array $data = [], array $shared = []): string
```

Page data and the shared render capabilities travel separately. Do not merge
capabilities into application view data, and do not make application code depend
on engine-specific layout concepts at the Kaly renderer boundary.

Layout inheritance and composition belong to the selected template engine and
templates.

Use the renderer already chosen by the application. Do not add Twig, Latte, or
kaly-tpl merely because Kaly supports it.

## Reserved render capabilities

Kaly provides request-bound render capabilities such as:

```text
i18n
url
asset
auth
csrf
csp
```

Keep controller view data free of these names. `ViewResponder` rejects a
collision with a `Kaly\Ex` before the engine runs. When calling `render()`
directly, a name present in both arrays resolves to the value in `$shared`.
With an empty `$shared` array, these names can be used as ordinary locals.

`$url` is the request-bound `Kaly\Router\UrlView`. `$url(...)` generates a
named route through `url()`. Use `$url->for([Controller::class, 'action'], $params)`
for a conventional controller/action url through `urlFor()`. Both are bound to
the locale of the render.

With kaly-tpl, application locals remain isolated between templates: pass
application data explicitly to partials and layouts when they need it. Output
escaping is explicit: `<?= $value ?>` writes raw HTML, so use `$v->e()`,
`$v->attr()`, `$v->url()` or `$v->json()` in the appropriate context.

In kaly-tpl 0.8, relative layout and partial names stay in the calling
template's namespace. Use a registered namespace such as `@booking/layout`
to cross a module boundary. Gate `autoDocblock()` explicitly when source
rewrites should be limited to debug mode.

The Kaly adapter uses kaly-tpl's per-render API (current integrations use
kaly-tpl `^0.8`). It forwards the capabilities as `sharedData` for the current
render, reaching layouts, includes and `each()` templates. Do not pass them
again in layout or partial data or register them as engine globals, since the
engine rejects those collisions.

Do not introduce process-global request state to make template variables
implicitly available.

With Twig, `include ... only` drops the parent context: pass the needed helpers
explicitly. Never install per-request globals on the shared Twig environment.

## Internationalization

Translation is request-locale aware.

Do not mutate a shared translator to change the current locale.

Use the request-bound/localized translator supplied by Kaly or an explicit
`LocalizedTranslator`.

For an application-designed `/{locale}/...` topology, project the placeholder
with the explicit `RouteLocale` middleware; `{locale}` is never reserved
globally.

Keep translation identifiers and parameters separate from already rendered
human text where delayed translation is required.

Do not add a global `t()` helper to application or domain code.

### Typed translation values

`LocalizedTranslator::resolve()` accepts exactly three display-value shapes:

| Content | Interpretation |
| --- | --- |
| `string` | literal text, returned unchanged |
| `TranslationKey` | typed catalog identifier (`id()` plus `domain()`) |
| `Translatable` | object carrying its own translation behavior |

```php
$i18n->resolve('Hello');               // literal, never translated
$i18n->resolve(ProductMessage::Saved); // catalog lookup
$i18n->resolve($message);              // the value translates itself
```

`resolve()` never guesses: a plain string is never reinterpreted as a catalog
id. When a value implements both contracts, `Translatable` wins. Use
`translate()` only for free-form catalog ids.

Backed enums are the expected `TranslationKey` implementation: the case value
is the message id, autocompletion and refactoring stay safe, and catalog
completeness can be checked by iterating `cases()`.

## User feedback

`Kaly\Core\Feedback` is experimental while consumers prove the contract. It
contains three small primitives:

- `MessageType`: semantic severity (`Success`, `Info`, `Warning`, `Error`),
  never a CSS class;
- `Message`: immutable literal or translatable feedback;
- `Flash`: session-backed deferred feedback, consumed explicitly once.

Immediate feedback belongs in the current response and does not need a session:

```php
return new View('shop/_confirmation', [
    'message' => Message::success('Product saved.'),
]);
```

Post/redirect/get feedback is deferred through the session. In a controller
with `Flash` injected:

```php
$message = Message::success(ProductMessage::Saved);

$this->flash->add($this->ctx()->session(), $message);
```

Then consume it only when rendering the destination document:

```php
return new View('shop/product', [
    'feedback' => $this->flash->consume($this->ctx()->session()),
]);
```

`consume()` is deliberately destructive so a partial or AJAX render cannot
drain the queue by accident. Catalog-backed messages can keep their translation
id, domain, parameters and fallback portable and translate at presentation time.
Deferred parameters are limited to null and scalar values. Custom `Translatable`
objects are application objects and must be materialized with
`toLiteral($i18n)` before flashing them.

Rendering stays explicit: resolve the text with `$i18n->resolve($message)`,
escape it with the template engine, and map `MessageType` to the application's
own markup or design-system class. Translation never marks text as safe HTML.

The HTTP status and feedback severity stay independent: a 200 can carry a
warning, a 422 can carry errors, and a POST can redirect with deferred success
feedback.

### AJAX redirect caveat

Do not rely on flash feedback surviving an AJAX redirect. A redirected `fetch()`
can request the target once invisibly and again during browser navigation, and
`X-Requested-With` cannot distinguish those two reads. Prefer immediate
fragments for AJAX operations that stay on the page, or leave redirecting
submissions to the browser. Read the package's `docs/feedback.md` before
changing feedback behavior.
