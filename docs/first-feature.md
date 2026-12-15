---
layout: default
title: Your first feature
nav_order: 1
---
# Your first feature

This guide builds one small feature in a scaffolded application: a JSON article
list and detail action, then a first HTTP test, then an optional HTML version.
Every changed file is shown in full at the step where it changes.

The examples use the conventions exactly as they are generated. No base
controller, route declaration, service layer or test base class is needed.

## Start from the scaffold

Create the application and the `Blog` module:

```bash
composer require lekoala/kaly nyholm/psr7
vendor/bin/kaly init
vendor/bin/kaly make:module Blog
php -S 127.0.0.1:8000 -t public public/index.php
```

`init` creates the application composition in `bootstrap.php` and the public
entry point. `make:module Blog` creates `modules/Blog/config.php` and a first
controller. Because the module directory is `Blog`, its conventional URL prefix
is `/blog`.

Keep the server running while trying the examples. In another terminal, use
`curl` from the project root.

## 1. Add a conventional action

Create `modules/Blog/src/Controller/ArticleController.php`:

<!-- example: stage1/modules/Blog/src/Controller/ArticleController.php -->
```php
<?php

declare(strict_types=1);

namespace Blog\Controller;

final class ArticleController
{
    public function show(int $id): array
    {
        return [
            'id' => $id,
            'title' => 'Article ' . $id,
        ];
    }
}
```

No route declaration is needed. The convention maps:

```text
GET /blog/article/show/1  ->  Blog\Controller\ArticleController::show(1)
```

Try a valid article:

```bash
curl -i http://127.0.0.1:8000/blog/article/show/1
```

Expected result:

```text
HTTP/1.1 200 OK
Content-Type: application/json

{"id":1,"title":"Article 1"}
```

Now try an invalid integer:

```bash
curl -i http://127.0.0.1:8000/blog/article/show/nope
```

Expected result: `404 Not Found`. The route segment is part of the URL, so a
value that cannot be an `int` is not input to validate: the route simply does
not match.

## 2. Type and validate the list input

Create `modules/Blog/src/Input/ListingInput.php`:

<!-- example: stage2/modules/Blog/src/Input/ListingInput.php -->
```php
<?php

declare(strict_types=1);

namespace Blog\Input;

use Kaly\Http\Input\ValidatableInput;
use Kaly\Validation\Validator;

final readonly class ListingInput implements ValidatableInput
{
    public function __construct(
        public int $page = 1,
    ) {}

    public function validate(Validator $validator): void
    {
        $validator->between('page', $this->page, min: 1);
    }
}
```

Change `modules/Blog/src/Controller/ArticleController.php` to:

<!-- example: stage2/modules/Blog/src/Controller/ArticleController.php -->
```php
<?php

declare(strict_types=1);

namespace Blog\Controller;

use Blog\Input\ListingInput;

final class ArticleController
{
    public function index(ListingInput $input): array
    {
        return [
            'page' => $input->page,
            'items' => [
                ['id' => 1, 'title' => 'First article'],
            ],
        ];
    }

    public function show(int $id): array
    {
        return [
            'id' => $id,
            'title' => 'Article ' . $id,
        ];
    }
}
```

`GET /blog/article` reaches `index()`. The trailing `ListingInput` consumes
query string and body values; it consumes no route segment. Its constructor is
the schema, while `validate()` carries the business rule.

Try the three distinct outcomes:

```bash
curl -i 'http://127.0.0.1:8000/blog/article'
curl -i 'http://127.0.0.1:8000/blog/article?page=foo'
curl -i 'http://127.0.0.1:8000/blog/article?page=0'
```

Expected statuses:

| URL | Status | Meaning |
| --- | ---: | --- |
| `/blog/article` | `200` | the default `page = 1` is used |
| `/blog/article?page=foo` | `400` | `foo` cannot be represented as an `int` |
| `/blog/article?page=0` | `422` | the value is an integer but violates `min: 1` |

## 3. Inject a dependency when it becomes useful

The list should link to its first article. URL generation depends on the
current request, so inject `HttpContext` into the controller constructor. Do
not add it to the action signature: action parameters are route scalars plus at
most one trailing input object.

Change `modules/Blog/src/Controller/ArticleController.php` to:

<!-- example: stage3/modules/Blog/src/Controller/ArticleController.php -->
```php
<?php

declare(strict_types=1);

namespace Blog\Controller;

use Blog\Input\ListingInput;
use Kaly\Core\HttpContext;

final class ArticleController
{
    public function __construct(
        private HttpContext $ctx,
    ) {}

    public function index(ListingInput $input): array
    {
        return [
            'page' => $input->page,
            'items' => [
                ['id' => 1, 'title' => 'First article'],
            ],
            'links' => [
                'first' => $this->ctx->urlFor([self::class, 'show'], [1]),
            ],
        ];
    }

    public function show(int $id): array
    {
        return [
            'id' => $id,
            'title' => 'Article ' . $id,
        ];
    }
}
```

Try the list again:

```bash
curl -s 'http://127.0.0.1:8000/blog/article'
```

Expected result:

```json
{"page":1,"items":[{"id":1,"title":"First article"}],"links":{"first":"\/blog\/article\/show\/1"}}
```

JSON escapes slashes by default; the decoded link is `/blog/article/show/1`.
The URL is generated for the locale and routing configuration of the current
request instead of being concatenated by hand.

## 4. Write the first HTTP test

Three testing paths answer different needs:

| Need | Recommended path |
| --- | --- |
| Prove that the Kaly framework itself works without any test dependency | `consumer-proof/prove.php` in the framework repository |
| Test an application day to day | `lekoala/kaly-tests`, with explicit resources |
| Keep an existing runner such as PHPUnit | `Kaly\Test\TestClient` inside that runner |

For an application, install `kaly-tests` as a development dependency:

```bash
composer require --dev lekoala/kaly-tests
```

Create `tests/resources.php`:

<!-- example: stage4/tests/resources.php -->
```php
<?php

declare(strict_types=1);

use Kaly\Core\App;
use Kaly\Test\TestClient;
use Kaly\Tests\Resource\ResourceDefinitions;

return ResourceDefinitions::create()
    ->factory(
        App::class,
        static function (): App {
            /** @var App $app */
            $app = require dirname(__DIR__) . '/bootstrap.php';

            try {
                return $app->boot();
            } catch (Throwable $exception) {
                $app->shutdown();

                throw $exception;
            }
        },
        static function (App $app): void {
            $app->shutdown();
        },
    )
    ->factory(
        TestClient::class,
        static fn(App $app): TestClient => TestClient::for($app),
    );
```

The resource file is the composition boundary: it owns boot and cleanup. Test
cases declare the typed resources they use instead of repeating lifecycle code.

Create `tests/Article.test.php`:

<!-- example: stage4/tests/Article.test.php -->
```php
<?php

declare(strict_types=1);

use Kaly\Test\TestClient;

use function Kaly\Tests\expectResponse;
use function Kaly\Tests\test;

return [
    test('the article list is typed and validated', function (TestClient $client): void {
        expectResponse($client->get('/blog/article')->response())
            ->toHaveStatus(200)
            ->toHaveJsonSubset([
                'page' => 1,
                'links' => ['first' => '/blog/article/show/1'],
            ]);

        expectResponse($client->get('/blog/article?page=foo')->response())->toHaveStatus(400);
        expectResponse($client->get('/blog/article?page=0')->response())->toHaveStatus(422);
    }),

    test('an article is shown by id', function (TestClient $client): void {
        expectResponse($client->get('/blog/article/show/1')->response())
            ->toHaveStatus(200)
            ->toHaveJson(['id' => 1, 'title' => 'Article 1']);

        expectResponse($client->get('/blog/article/show/nope')->response())->toHaveStatus(404);
    }),
];
```

Run the suite directly:

```bash
php vendor/bin/kaly-tests
```

Expected result: two passing tests. The exact timing lines vary; the important
part is `Tests: 2, passed: 2, failed: 0, errors: 0`.

With PHPUnit or another existing runner, use the same `TestClient` boundary and
let that runner own its test lifecycle. See [Testing](testing.md) for the
complete `TestClient` contract and [the kaly-tests documentation](https://github.com/lekoala/kaly-tests)
for resources, isolation and selection.

## 5. Optional: add the HTML version

JSON and HTML are separate application interfaces. Install the default template
engine only when the feature needs HTML:

```bash
composer require lekoala/kaly-tpl
```

Add a `page()` action alongside the JSON action. Change
`modules/Blog/src/Controller/ArticleController.php` to:

<!-- example: stage5/modules/Blog/src/Controller/ArticleController.php -->
```php
<?php

declare(strict_types=1);

namespace Blog\Controller;

use Blog\Input\ListingInput;
use Kaly\Core\HttpContext;
use Kaly\View\View;

final class ArticleController
{
    public function __construct(
        private HttpContext $ctx,
    ) {}

    public function index(ListingInput $input): array
    {
        return [
            'page' => $input->page,
            'items' => [
                ['id' => 1, 'title' => 'First article'],
            ],
            'links' => [
                'first' => $this->ctx->urlFor([self::class, 'show'], [1]),
            ],
        ];
    }

    public function show(int $id): array
    {
        return [
            'id' => $id,
            'title' => 'Article ' . $id,
        ];
    }

    public function page(int $id): View
    {
        return View::of('article/show', [
            'id' => $id,
            'title' => 'Article ' . $id,
        ]);
    }
}
```

Create `modules/Blog/templates/article/show.phtml`:

<!-- example: stage5/modules/Blog/templates/article/show.phtml -->
```php
<h1><?= $v->e($title) ?></h1>
<p>Article #<?= $v->e($id) ?></p>
```

A view without a namespace belongs to the module that owns the route, so
`View::of('article/show')` in `Blog` resolves to this module template. kaly-tpl
uses the `.phtml` extension.

Try it:

```bash
curl -i http://127.0.0.1:8000/blog/article/page/1
```

Expected result:

```text
HTTP/1.1 200 OK
Content-Type: text/html

<h1>Article 1</h1>
<p>Article #1</p>
```

The JSON action remains available at `/blog/article/show/1`. Keep the two
actions separate when both interfaces matter; do not infer the application
contract from the presence of a template engine.

## Where to go next

- [Routing](routing.md) for conventional and explicit URLs;
- [Request lifecycle](http-context.md#the-pipeline) to follow a request through
  routing, dispatch, and response finalization;
- [Request input](input.md) for input conversion and validation;
- [Views](views.md) for layouts, partials and renderer selection;
- [Testing](testing.md) for cookies, redirects and application test clients;
- [Application structure](application-structure.md) when persistence or a
  domain service becomes necessary.
