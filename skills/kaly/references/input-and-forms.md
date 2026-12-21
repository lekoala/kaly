# input and forms

## The input pipeline

```text
PSR-7 request
  query string + parsed body
    -> InputMapper
      typed RequestInput
        -> ValidatableInput / Validator
          application or domain operation
            -> View / JsonResult / Message
```

Every action argument has exactly one origin, visible from its type:

```text
constructor                 services, request, context
action scalar parameters    route segments
one trailing RequestInput   query string and parsed body
return value                the response
```

Services belong to the constructor. Never type-hint a service in an action:
the dispatcher supplies action arguments and refuses other object parameters.

## RequestInput

A `Kaly\Http\Input\RequestInput` is a plain readonly DTO whose promoted
constructor is the schema. There are no attributes and no separate mapping
configuration:

```php
use Kaly\Http\Input\RequestInput;

final readonly class SearchOrdersInput implements RequestInput
{
    public function __construct(
        public string $query,
        public int $page = 1,
        public ?OrderStatus $status = null,
    ) {}
}
```

Rules:

- zero or one input per action;
- it is always the last action parameter;
- route segments never merge into it;
- missing values use constructor defaults, then `null` when nullable;
- in form-style input, an empty value counts as missing for every type except
  `string`.

The default `InputMapper` supports `string`, `int`, `float`, `bool`, `array`,
backed enums and concrete civil values (`Kaly\Time\CivilDate`,
`CivilTimeOfDay`, `CivilDateTime`). It deliberately does not construct nested
inputs or arbitrary application value objects. Richer mapping is an
application-provided `InputMapperInterface`.

Civil values are the right representation for HTML `date`, `time` and
`datetime-local` fields when the application means a calendar or wall-clock
value rather than an instant:

```php
use Kaly\Http\Input\RequestInput;
use Kaly\Time\CivilDate;
use Kaly\Time\CivilTimeOfDay;

final readonly class AppointmentInput implements RequestInput
{
    public function __construct(
        public CivilDate $date,
        public CivilTimeOfDay $time,
    ) {}
}
```

Query string and body values merge without a hidden winner. Repeating the same
value is accepted; sending contradictory values for one key is a client error.

## Mapping is not validation

Mapping answers "can this data be represented by this type?". Validation
answers "is this typed value acceptable?". Keep user-facing constraints out of
the constructor so a form can always be rebuilt from invalid submitted values.

Implement `Kaly\Http\Input\ValidatableInput` when the input carries rules:

```php
use Kaly\Http\Input\ValidatableInput;
use Kaly\Validation\Validator;

final readonly class PaginationInput implements ValidatableInput
{
    public function __construct(
        public int $page = 1,
        public int $limit = 20,
    ) {}

    public function validate(Validator $v): void
    {
        $v->between('page', $this->page, min: 1);
        $v->between('limit', $this->limit, 1, 100);
    }
}
```

`Validator` collects violations instead of stopping at the first failure.
Rules ignore `null` because nullability belongs to the PHP type. A violation
carries a stable machine `code`, a translatable `messageId`/`domain`, and an
always displayable fallback.

## Status codes

Do not collapse the three failure modes:

| Case | Example | Status |
| --- | --- | --- |
| route segment does not fit its type | `/order/edit/foo` | 404 |
| typed input cannot be built | `?page=foo` | 400 |
| typed input is refused | `?page=-4` | 422 |

An action that declares the input lets the dispatcher enforce this contract.
`InputException` carries the 400 and `ValidationException` the 422; JSON
clients receive `application/problem+json` with structured errors.

## Re-rendering a form

For HTML forms, use `InputMapperInterface::mapResult()` when the action must
redisplay the submitted values and violations instead of throwing:

```php
$result = $this->inputs->mapResult($this->request, CheckoutInput::class);

if (!$result->isValid()) {
    return new View('shop/checkout', [
        'values' => $result->values,
        'errors' => $result->validation,
    ], status: $result->status());
}

$input = $result->require();
```

`$result->values` are the merged submitted values before coercion, so the form can
normally be rebuilt with what the client sent. When the query string and body
contradict each other for one key, the query value is retained: there is no
single representation faithful to both sources. `require()` returns the typed
input on success. Inject the mapper into the controller constructor; do not read
query or body arrays in application services.

## JSON bodies

PSR-7 does not require a server to parse JSON bodies. `JsonBodyParser` is the
opt-in middleware that decodes `application/json` and `application/*+json`
into the parsed body for `POST`, `PUT`, `PATCH` and `DELETE` requests. Other
methods, including `GET`, are not decoded and therefore provide no parsed JSON
body to the input mapper. Register it in the routed band so routing and method
matching happen before representation parsing:

```php
use Kaly\Http\Middleware\JsonBodyParser;

$app->middleware->routed(new JsonBodyParser(streams: $streamFactory));
```

An already parsed body wins and is not rechecked by this middleware. Empty
bodies, invalid JSON and scalar or `null` documents are a 400. Arrays are
accepted by default; use `new JsonBodyParser(allowArrays: false)` when an
operation requires an object. That option applies only to a body decoded by
this middleware: when an earlier parser may already have supplied the body,
validate that representation separately. Content-Type policy remains the
application's decision.

## Forms presentation

Kaly itself owns the request boundary: input mapping, validation, routing,
CSRF and rendering. It intentionally does not bundle a form-rendering system.

For rich server-rendered forms, use the optional
[`kaly-forms`](https://github.com/lekoala/kaly-forms) integration recipe in the
installed package documentation. It converts Kaly values and violations into a
self-rendering `Form` without coupling validation or request handling to HTML
presentation. Do not add or reinvent a form package before reading that recipe.
