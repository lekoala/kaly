---
layout: default
title: JSON APIs
nav_order: 12
---
# JSON APIs

Return data, not responses. A plain `array` is rendered as a 200 JSON response;
`JsonResult::of()` sets the status code and headers:

```php
public function show(int $id): array
{
    return ['id' => $id, 'name' => $this->products->name($id)];
}

public function create(CreateInput $input): JsonResult
{
    $product = $this->products->create($input->name);
    return JsonResult::of(['id' => $product->id], 201);
}
```

Errors follow the client: a JSON client gets `application/problem+json`
(RFC 9457), an HTML client gets a page. HTTP exceptions (`NotFoundException`,
`ValidationException` → 422, `MethodNotAllowedException` → 405 with `Allow`)
are expected outcomes with a public body; anything else is logged and becomes
a 500 that leaks nothing. Input and validation failures carry an `errors` list
of `{field, code, message}` entries instead of a free-form `detail`, with
`field: null` for global errors.

## JSON request bodies

PSR-7 leaves the parsed body to the server, and a SAPI only parses form bodies.
A typed `RequestInput` therefore needs a JSON body decoded into
`getParsedBody()` before the dispatcher maps it. `JsonBodyParser` is the
explicit, opt-in middleware for that:

```php
use Kaly\Http\Middleware\JsonBodyParser;

$app->middleware()->routed(new JsonBodyParser(streams: $streamFactory));
```

Run it in the **routed** band, not before routing. The route decides whether the
URL exists and whether the method is allowed; only then does the representation
matter. A malformed body on `POST /api/products/7/` must not turn a 405 into a
400.

- `application/json` and `application/*+json` are parsed and nested objects
  become associative arrays. A seekable body is rewound and stays readable.
  A non-seekable body is buffered into a new stream through the PSR-17 stream
  factory; without a factory the middleware refuses it before consuming it.
- An already parsed body wins; the middleware never overwrites a server or
  upstream decision.
- An empty body, invalid JSON, and a scalar or `null` document are a 400.
- Arrays are accepted by default. An operation whose schema is an object only
  can refuse them explicitly: `new JsonBodyParser(allowArrays: false)`. That
  option applies to bodies the middleware decodes; an already parsed body is
  left intact and must have been constrained by whoever parsed it.
- Content-Type policy stays the application's: the parser deliberately does
  not reject other media types.

The middleware is opt-in: an application that only receives HTML forms never
pays for it, and an API can compose it with its own error-format policy.

When an operation refuses a representation, the standard exceptions are
available: `UnsupportedMediaTypeException` (415) for a body the operation does
not accept, and `NotAcceptableException` (406) when no acceptable response
representation can be produced.

```php
$client->get('/api/products/7/')
    ->assertStatus(200)
    ->assertHeader('Content-Type', 'application/json')
    ->assertJson(['id' => 7, 'name' => 'Bike']);

$client->post('/api/products/', ['json' => ['name' => 'Bike']])
    ->assertStatus(201);
```

Version by module, not by prefix hack: a `v2` module mounts its own segment
with its own tables, and both versions coexist. See [Routing](routing.md) and
[Testing](testing.md).

For ETag or Last-Modified revalidation, inject `Kaly\Http\ConditionalRequest`
and return an empty PSR-7 304 response before serialization when it matches.
See [Conditional responses](serving.md#conditional-responses) for the contract,
shared cache headers and a JSON example.

