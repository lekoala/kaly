---
layout: default
title: Views
nav_order: 9
---
# Views

Kaly is renderer agnostic. The core only exposes:

- `Kaly\View\View` — a controller result: `View::of('template', $data)` (`@module/template`
  for another module);
  `withStatus(404)` answers with another status code;
- `Kaly\View\RendererInterface` — `render(string $template, array $data = [], array $shared = []): string`,
  provided by [`lekoala/kaly-contracts`](https://github.com/lekoala/kaly-contracts) like the task
  interfaces: an adapter for any engine can be written and tested against the contract alone;
- optional capabilities `TemplateLocatorInterface` (`has()`) and `TemplatePathRegistryInterface` (`setPath()`).

Controllers return a `View`; the dispatcher delegates to `Kaly\Core\ViewResponder`,
which renders it through the configured `RendererInterface`. The same responder
renders application error views selected by `Kaly\Core\ErrorViewInterface` (see
[application error pages](application-structure.md#custom-html-error-pages)).
An `array` is returned as JSON (200), a
`Kaly\Http\JsonResult::of($data, 201)` as JSON with its status code and headers,
a `string` as HTML.

Once `lekoala/kaly-tpl` is installed, Kaly binds it as the default renderer when
the application has not bound `RendererInterface` itself. The default is lazy and
applied after module configuration and `App::configure()`, so an explicit choice
always wins. Without any renderer, returning a `View` throws and the exception
points to `composer require lekoala/kaly-tpl`.

kaly-tpl namespaces start with an ASCII letter or `_`, followed by ASCII letters,
digits, `_`, `.` or `-`. If a module id with templates cannot be represented in that alphabet
(for example an accented id), Kaly leaves the renderer unbound rather than letting
the optional default break application boot; use an ASCII-compatible module id or
bind another renderer explicitly.

## Page data and shared capabilities

A render carries two distinct things, as two separate arrays:

```text
$data    page data owned by the application (a user, a product...)
$shared  the capabilities Kaly contributes to the whole render
```

They travel separately, so page data can never silently replace a capability.
The six capabilities are reserved for the whole render:

| Name | Capability |
| --- | --- |
| `i18n` | a translator bound to the locale of the request |
| `url` | an url generator bound to the locale of the request |
| `asset` | an asset url generator |
| `auth` | a read-only view over the request authentication |
| `csrf` | the CSRF token and the field names |
| `csp` | the CSP nonce of the response |

`ViewResponder` rejects page data containing one of these names with a
`Kaly\Ex` before the engine runs. The reserved names are simply the keys of the
shared array: the internal `Kaly\Core\RenderEnvironment` is built by `ViewResponder`
and composes the domains; it holds references, not copies, so CSRF and CSP stay
lazy and `auth` observes the request authentication. Each render gets its own
capabilities, and an adapter never stores them on a shared engine: two renders
never leak a locale, a token or a nonce into each other.

A renderer called directly, outside the responder, applies the contract rule
instead: when a name exists in both `$data` and `$shared`, the shared value
wins, and `$shared` may be empty. What a composed template scope (layout,
partial) receives stays the engine's own scoping rule: Twig's
`include ... only`, for instance, drops the parent context on purpose.

## Engine syntax

The guarantee is common; the expression is the engine's. The capabilities are
injected as variables the engine understands.

### kaly-tpl

`$v` keeps its native meaning (composition, escaping, formatting); the
capabilities are ordinary variables:

```php
<h1><?= $v->e($i18n->translate('account.title')) ?></h1>
<a href="<?= $v->url($url('account')) ?>">Account</a>
<?= $v->e($asset('app.css')) ?>
```

`$url('account')` generates the url, `$v->url(...)` escapes it for a URL
context: keep the two distinct.

`$url->for([ProductsController::class, 'edit'], [$id])` generates the
conventional url of a controller action with the same render locale. Use the
explicit `for()` method; `__invoke()` remains the named-route shorthand.

Use `$v->date($date)`, `$v->time($date)` and `$v->datetime($date)` for localized
display. Keep persistence and serialization formats at their own boundaries;
the view formatter handles presentation styles such as `short` and `medium`.

A kaly-tpl engine formats with the locale configured on the engine
(`$engine->locale(...)`), which suits an application that serves one locale. A
multilingual worker keeps that default and derives the formatter of each render
from the locale of the request:

```php
use Kaly\Tpl\DefaultValueFormatter;
use Kaly\Tpl\ValueFormatter;
use Kaly\View\Adapter\KalyTplRenderer;
use Kaly\View\RendererInterface;

$formatters = [
    'fr' => new DefaultValueFormatter('fr_BE', 'EUR', new DateTimeZone('Europe/Brussels')),
    'nl' => new DefaultValueFormatter('nl_BE', 'EUR', new DateTimeZone('Europe/Brussels')),
];

$definitions->instance(RendererInterface::class, new KalyTplRenderer(
    $engine,
    formatterFor: function (string $locale): ?ValueFormatter {
        return $formatters[$locale] ?? null;
    },
));
```

The callback receives the locale the `i18n` capability carries and returns the
formatter for that render only — kaly-tpl 0.4 threads it through the page, its
partials and its layouts, and the shared engine is never mutated. Returning
`null` (an unknown locale) keeps the engine default. Keep the formatter
instances in the map: `DefaultValueFormatter` reuses its ICU formatters across
calls, an advantage a fresh instance per render would lose.

### Twig

`TwigRenderer` installs a small Kaly extension that exposes the capabilities
idiomatically, and injects the rest as variables:

{% raw %}
```twig
{{ 'account.title'|trans }}
{{ url('account') }}
{{ asset('app.css') }}
{{ csrf.token() }}
{{ csp.nonce }}
{% if auth.allows('account.edit') %}...{% endif %}
```
{% endraw %}

The extension is stateless: every helper reads the capability from the context of
the current render. Configure the Twig environment completely before wrapping it
in `TwigRenderer`, which is the last step of the configuration; a conflicting
`trans`, `url` or `asset` already provided by another extension is a
configuration error rather than a silent override.

### Latte

The capabilities are typed render parameters:

```latte
<h1>{$i18n->translate('account.title')}</h1>
<a href="{$url('account')}">Account</a>
{$asset('app.css')}
```

## Composition and partials

Layout and template inheritance stay the engine's business: `RendererInterface`
is deliberately limited to `render()`. Twig, Latte and kaly-tpl each have their
own composition mechanism, and the contract must not embed one engine's feature.
A controller chooses the view; the template chooses its layout.

The kaly-tpl adapter forwards the capabilities as per-render shared data.
They are available in the page, layouts, includes and `each()` templates. Page
data stays local to the root template; pass any page values needed by a layout
or partial explicitly:

```php
$v->layout('layout', ['title' => $title]);
```

Do not pass the reserved capabilities again through layout or partial data, or
register them as engine globals: a collision is rejected.

With Twig, `include ... only` drops the parent context on purpose, so the
capabilities are gone too. Pass the ones the partial needs explicitly, eg
{% raw %}`{% include 'partial.twig' with {url: url} only %}`{% endraw %}. A Kaly helper whose
capability is missing fails with an explicit error instead of recovering a
hidden parent context. Never install per-request globals on the shared Twig
environment: a global mutated for one request leaks into the next in a worker.

## Choosing a renderer

| Engine   | When | Adapter |
|----------|------|---------|
| kaly-tpl | default once installed: plain PHP templates, explicit escaping, friendly to IDE and static analysis | `Kaly\View\Adapter\KalyTplRenderer` |
| Latte    | a template language with automatic, contextual escaping | `Kaly\View\Adapter\LatteRenderer` |
| Twig     | an existing Twig ecosystem | `Kaly\View\Adapter\TwigRenderer` |

Adapters are optional: install the engine you want and register the adapter as the
`RendererInterface` when the default does not fit. Kaly never abstracts engine-specific
features (extensions, filters, sandbox, blocks): configure those directly on the engine.

### kaly-tpl (default)

```bash
composer require lekoala/kaly-tpl:^0.8
```

No `RendererInterface` binding is needed: Kaly registers `ViewEngine` as a lazy service,
enables engine debugging with `App::isDebug()`, registers every module `templates/`
directory on it, and creates a `KalyTplRenderer` around that same engine. Configure the
engine through a container callback when the application needs custom escaping,
formatting or managed template docblocks.

With kaly-tpl 0.8, calling `autoDocblock()` enables source rewrites even when
engine debugging is off. To restrict generation to debug mode, pass the
application's setting explicitly. Use `allowedRoots` to narrow the writable
template directories further.

```php
use Kaly\Core\App;
use Kaly\Di\Container;
use Kaly\Tpl\ViewEngine;

$di->callback(
    ViewEngine::class,
    static fn(ViewEngine $view, Container $container) =>
        $view->autoDocblock($container->get(App::class)->isDebug()),
);
```

Replace the engine definition when the application needs another root or construction
options. The default renderer still consumes this service:

```php
use Kaly\Tpl\ViewEngine;

$di->factory(
    ViewEngine::class,
    static fn(): ViewEngine => new ViewEngine(__DIR__ . '/views'),
);
```

An explicit `RendererInterface` binding, such as a manually configured `KalyTplRenderer`,
Latte or Twig adapter, still takes precedence over the default kaly-tpl composition.

kaly-tpl uses plain PHP, so output escaping is explicit. `<?= $value ?>` writes raw
HTML; escape values in the context where they appear:

```php
<h1><?= $v->e($title) ?></h1>
<a href="<?= $v->url($url('account')) ?>">Account</a>
```

Use `$v->e()` for HTML text, `$v->attr()` for attributes, `$v->url()` for urls and
`$v->json()` for JSON embedded in HTML.

Mago's PHP analyzer can also check kaly-tpl's `.phtml` files. Add `phtml` to
`[source].extensions` alongside `php`, include your template directories in
`[source].paths`, and supply `@var` annotations or let kaly-tpl generate them
during a render with managed docblocks enabled. See the [kaly-mago kaly-tpl integration](https://github.com/lekoala/kaly-mago#kaly-tpl).

### Latte

```bash
composer require latte/latte
```

```php
use Kaly\View\Adapter\LatteRenderer;
use Kaly\View\RendererInterface;
use Latte\Engine;
use Latte\Loaders\FileLoader;

$latte = new Engine();
$latte->setLoader(new FileLoader(__DIR__ . '/views'));

$definitions->instance(RendererInterface::class, new LatteRenderer($latte));
```

### Twig

```bash
composer require twig/twig
```

```php
use Kaly\View\Adapter\TwigRenderer;
use Kaly\View\RendererInterface;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

$twig = new Environment(new FilesystemLoader(__DIR__ . '/views'));

$definitions->instance(RendererInterface::class, new TwigRenderer($twig));
```

## Module templates

When the configured renderer implements `TemplatePathRegistryInterface`, Kaly registers each
module `templates/` directory under the module id (the decamelized module name): the `@shop`
namespace points to `modules/Shop/templates/`. A page is referenced with the engine's native
name, such as `@shop/page` for kaly-tpl or `@shop/page.latte` for Latte.

A controller view without a namespace belongs to the module that owns the route:
`View::of('page')` in `Shop` renders `@shop/page` when the renderer implements
`TemplateLocatorInterface`. There is no silent fallback to a same-named root template: a
missing module template is an error. Names are engine-native, so the Latte or Twig spelling
is `View::of('page.latte')` or `View::of('page.twig')`, resolved as `@shop/page.latte` or
`@shop/page.twig`. `View::of('@other/page')` and the `other::page` spelling stay explicit.
Error views are application-level rather than controller views: they keep the plain name
whether or not routing had already matched a module, as does any other route-less render.

This registration is automatic with `kaly-tpl`, Latte (`LatteRenderer` resolves namespaces
through its loader) and Twig (`TwigRenderer` registers them on a `FilesystemLoader`, which is
the default setup). A renderer backed by a non-filesystem loader (a Twig `ArrayLoader`, a
Latte `StringLoader`) cannot register module paths automatically. Module-first resolution is
still semantic rather than loader-specific: store its module templates under namespaced
logical names, and do not confuse inline template source with a Kaly template name.

Names referenced inside a template are resolved by the engine, not by `ViewResponder`.
The zero-configuration engine uses the templates directory of the module mounted on `/` as its
unnamespaced root when one exists, so single-module applications can compose layouts and
partials without repeating a path. With kaly-tpl 0.8, `layout()`, `inc()` and `each()`
resolve unqualified names in the calling template's namespace. For example,
`@shop/index` resolves `layout` as `@shop/layout`, even if a global layout
exists. Missing local templates fail without a global fallback. Qualify
references when crossing module boundaries:

```php
$v->layout('@shop/layout');
echo $v->inc('@shop/_card', ['product' => $product]);
```
