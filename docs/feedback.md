---
layout: default
title: Feedback
nav_order: 12
---
# Feedback

User feedback is a small experimental primitive shared by redirects, ordinary
HTML responses and AJAX responses: `MessageType` carries a semantic severity,
`Message` carries literal or translatable text, and `Flash` persists messages
in the session until an explicit one-time consumption. It lives in
`Kaly\Core\Feedback` because it composes the Http session contract with the
i18n contracts; neither lower layer owns that composition.

The severity is not a CSS variant. Map `MessageType::Error` to `danger` in
Actual CSS, to `alert-danger` in Bootstrap, or to any other presentation in the
consumer. Escaping and markup stay consumer-owned too.

## Creating messages

A plain string is always literal text, never a translation id:

```php
use Kaly\Core\Feedback\Message;

$message = Message::success('Product saved.');
```

A typed `TranslationKey` is translated at presentation time with the locale of
that presentation. Parameters travel with the message. Immediate translation
follows the `TranslatorInterface` parameter bag; deferred feedback uses a
stricter portable subset of null and scalar values, so object parameters such
as `Stringable` values must be materialized first:

```php
use Kaly\I18n\TranslationKey;

enum ProductMessage: string implements TranslationKey
{
    case Saved = 'product.saved';

    public function id(): string
    {
        return $this->value;
    }

    public function domain(): ?string
    {
        return 'products';
    }
}

$message = Message::success(
    ProductMessage::Saved,
    parameters: ['%name%' => $product->name],
    fallback: 'Product saved.',
);
```

For a free-form catalog id, say so explicitly with `translation()`; Kaly never
reinterprets the string passed to `success()` as an id:

```php
use Kaly\Core\Feedback\MessageType;

$message = Message::translation(
    MessageType::Success,
    'product.saved',
    parameters: ['%name%' => $product->name],
    domain: 'products',
    fallback: 'Product saved.',
);
```

A missing translation uses the fallback when one exists, including when the
missing id itself contains a replaced parameter. Without a fallback, the
translator's missing-key result (the parameterized id) remains visible, which
is preferable to inventing another translation layer.

A custom `Translatable` is supported for immediate feedback. It is an
application object, not a portable session representation: materialize it
explicitly before flashing it, accepting that the current locale is frozen.

```php
// Immediate rendering needs no Flash at all
return new View('shop/_confirmation', ['message' => $message]);

// Deferred feedback freezes the current locale explicitly
$flash->add($session, $message->toLiteral($i18n));
```

Catalog-backed messages need no materialization when their parameters are
portable: their id, domain, parameters and fallback are serialization-safe
data and can stay untranslated until the next presentation.

## Post/Redirect/Get

Store the message before redirecting. The stateless service receives the
session explicitly, like `Csrf`:

```php
use Kaly\Core\Feedback\Flash;
use Kaly\Core\Feedback\Message;
use Psr\Http\Message\ServerRequestInterface;

final class ProductController extends AbstractController
{
    public function __construct(
        ServerRequestInterface $request,
        private readonly Flash $flash,
    ) {
        parent::__construct($request);
    }

    public function save(): never
    {
        // ... save the product

        $this->flash->add(
            $this->ctx()->session(),
            Message::success(ProductMessage::Saved, parameters: ['%name%' => $product->name]),
        );

        $this->redirectToRoute('shop:product', ['id' => $product->id]);
    }
}
```

Consume messages only when rendering the destination document, then pass them
to the view. Nothing consumes them automatically, so a partial render or an
AJAX endpoint cannot drain them by accident.

```php
public function show(): View
{
    return new View('shop/product', [
        'product' => $product,
        'feedback' => $this->flash->consume($this->ctx()->session()),
    ]);
}
```

The template resolves each message with its request-local translator and owns
the HTML:

```php
foreach ($feedback as $message) {
    $text = $i18n->resolve($message);
    // escape $text and choose the alert class here
}
```

Multiple messages keep their insertion order, including mixed severities. They
are scoped to their own session. The default queue key is `_feedback`; use a
different key when two independent queues share a session, for example a
public application and an admin interface:

```php
$feedback = new Flash();
$adminFeedback = new Flash('_admin_feedback');
```

## Immediate HTML and AJAX feedback

Feedback for the current response does not need session persistence. This is
the normal shape for an AJAX HTML success fragment:

```php
return new View('shop/_confirmation', [
    'message' => Message::success('Product saved.'),
]);
```

A validation failure is a 422 with immediate error feedback beside the form
state; it is not a flash message because there is no redirect:

```php
if (!$result->isValid()) {
    return new View('shop/form', [
        'values' => $result->values(),
        'errors' => $result->validation(),
        'feedback' => [Message::error('Some changes could not be applied.')],
    ], status: 422);
}
```

The HTTP status and the severity stay independent: a 200 can carry a warning,
a 422 can carry one or more errors, and a successful POST can redirect with a
303 plus deferred success feedback.

## AJAX redirects

Actual CSS currently follows a redirected `fetch()` before calling
`location.assign()`: the redirected URL can therefore be requested once by
`fetch()` and again by the browser navigation. Applications should not add a
flash-consumption rule based only on `X-Requested-With` to compensate: that
marker cannot distinguish the invisible followed GET from the real navigation,
and the first render can consume the message before the second one.

Kaly keeps no custom redirect-header protocol for now. The transport behavior
belongs to a separate Actual CSS AJAX design; until then, prefer immediate
fragments for AJAX operations that stay on the page, or leave redirecting
submissions to the browser. Do not rely on flash feedback surviving an AJAX
redirect.

## Storage format

`Flash` stores a list of arrays under `Flash::SESSION_KEY` (`_feedback`) by
default, never arbitrary PHP objects. A catalog-backed entry looks like:

```json
{
    "type": "success",
    "kind": "translation",
    "messageId": "product.saved",
    "parameters": {"%name%": "Acme Studio"},
    "domain": "products",
    "fallback": "Product saved."
}
```

This representation is suitable for native PHP sessions and JSON-oriented
backends. Message parameters are portable when they contain only null, finite
numbers, strings or booleans. Arrays and objects make the message non-portable:
arrays are outside the native replacement contract, while objects are
application values rather than serialization-safe data. `Flash` refuses such
application-created messages instead of silently degrading them.

Existing session storage is untrusted. When it contains malformed entries,
`add()` and `consume()` preserve the valid messages and discard the malformed
rows; they do not leave the queue permanently unusable. Native JSON validation
guards the portable representation against invalid UTF-8 and non-finite
numbers without introducing a serialization framework.

The API is experimental while consumers prove the representation. See
[Versioning](versioning.md#experimental).
