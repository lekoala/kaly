---
layout: default
title: Routing inspection recipe
nav_order: 4
---
# Routing inspection recipe

`Router::describe()` answers what the application declared: module mounts,
effective resolver order, explicit route tables and claimed prefixes.
`Router::compile()` compiles every declared route table without matching a
request. Neither method adds work to a normal request: tables remain lazy
unless a diagnostic explicitly inspects or compiles them.

The concrete `Kaly\Router\Router` exposes the two methods. `RouterInterface`
does not promise inspection, so an application script checks the implementation
it actually received:

```php
$router = $app->container()->get(RouterInterface::class);

if (!$router instanceof Router) {
    throw new RuntimeException('The application router does not support inspection');
}
```

Paths in the description stay local to their entry point. A route declared as
`/{slug}` remains `/{slug}`; the module mount, locale and claim prefix are
reported separately. Custom resolvers are reported by class and are never
executed or resolved from the container. The result contains only arrays and
scalars, so it can be encoded as JSON.

## An application `bin/routes.php` script

Kaly does not need a framework CLI for this diagnostic. A self-contained
application script is enough:

```php
<?php

declare(strict_types=1);

use Kaly\Router\Router;
use Kaly\Router\RouterInterface;
use Kaly\Util\Args;

require_once dirname(__DIR__) . '/vendor/autoload.php';

$args = Args::cli(
    $argv,
    flags: [
        'json' => 'Export the routing description as JSON',
        'check' => 'Compile every route table without printing the description',
    ],
    description: 'Inspect the routing declarations',
);

try {
    /** @var \Kaly\Core\App $app */
    $app = require dirname(__DIR__) . '/bootstrap.php';
    $app->boot();

    $router = $app->container()->get(RouterInterface::class);
    if (!$router instanceof Router) {
        fwrite(STDERR, "The application router does not support inspection\n");
        exit(1);
    }

    if ($args->flag('check')) {
        $router->compile();
        fwrite(STDOUT, "All route tables compiled successfully.\n");
        exit(0);
    }

    $description = $router->describe();
    if ($args->flag('json')) {
        echo json_encode(
            $description,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ) . "\n";
        exit(0);
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

$shortClass = static function (string $class): string {
    $position = strrpos($class, '\\');
    $short = $position === false ? $class : substr($class, $position + 1);
    return preg_replace('/Controller$/', '', $short) ?? $short;
};

$routeEntries = 0;
foreach ($description['modules'] as $id => $module) {
    $mounts = [];
    foreach ($module['mount'] as $locale => $segment) {
        $prefix = $segment === '/' ? '/' : '/' . $segment;
        $mounts[] = $locale === '*' ? $prefix : $locale . ':' . $prefix;
    }
    echo $id . '  ' . implode(', ', $mounts) . "\n";

    foreach ($module['resolvers'] as $resolver) {
        if ($resolver['type'] !== 'table') {
            echo '  ' . $resolver['type'] . '  ' . $resolver['class'] . "\n";
            continue;
        }

        echo "  table\n";
        foreach ($resolver['routes'] as $route) {
            $routeEntries++;
            $methods = $route['methods'] === [] ? 'ANY' : implode(',', $route['methods']);
            $target = $shortClass($route['controller']) . '::' . $route['action'];
            printf("    %-7s %-24s %s\n", $methods, $route['path'], $target);
        }
    }
}

if ($description['claims'] !== []) {
    echo "\nClaims\n";
    foreach ($description['claims'] as $claim) {
        $routeEntries += count($claim['routes']);
        $locale = $claim['locale'] === null ? '' : ' (' . $claim['locale'] . ')';
        echo '  ' . $claim['prefix'] . $locale . '  ' . $claim['module'] . "\n";
    }
}

echo "\n"
    . count($description['modules']) . ' modules · '
    . $routeEntries . ' route entries · '
    . count($description['claims']) . " claims\n";
```

## Readable list

```text
$ php bin/routes.php

app  /
  table
    GET     /a-propos                Contact::index
  custom  App\PageResolver
  convention  Kaly\Router\ConventionResolver

shop  fr:/boutique, en:/shop
  table
    GET     /produit/{slug}          Product::show
    GET     /product/{slug}          Product::show
  convention  Kaly\Router\ConventionResolver

Claims
  /actualites (fr)  blog
  /news (en)  blog

3 modules · 5 route entries · 2 claims
```

The exact order is the effective one: claims are longest-prefix first, and
module resolvers use the order established by their priorities and declaration
order. Locale-specific routes are separate compiled entries, so one translated
declaration can appear once per locale. A localized claim only lists the routes
accessible under its prefix — the entries of its locale plus the
locale-independent ones — so the route count matches what requests can reach.

## JSON export

```bash
php bin/routes.php --json > routing.json
```

The export is suitable for a developer, another script or an agent. A typical
fragment is:

```json
{
    "defaultModule": "app",
    "locales": ["fr", "en"],
    "localePrefixes": true,
    "trailingSlash": "add",
    "modules": {
        "shop": {
            "namespace": "Shop",
            "mount": {
                "fr": "boutique",
                "en": "shop"
            },
            "localized": true,
            "middlewares": [],
            "resolvers": [
                {
                    "type": "table",
                    "class": "Kaly\\Router\\TableResolver",
                    "routes": [
                        {
                            "path": "/produit/{slug}",
                            "locale": "fr",
                            "methods": ["GET"],
                            "name": "product",
                            "controller": "Shop\\Controller\\ProductController",
                            "action": "show",
                            "priority": 0,
                            "middlewares": []
                        }
                    ]
                }
            ]
        }
    },
    "claims": []
}
```

## CI verification

```text
$ php bin/routes.php --check

All route tables compiled successfully.
```

On a declaration error, the script writes the existing exception message to
`STDERR` and exits with a non-zero status. `compile()` is idempotent after
success and stops at the first error.

A successful compile means that every declared route table can be normalized,
its action signatures can be satisfied, and its middleware classes are valid.
It does not execute custom resolvers, instantiate controllers, enumerate
conventional controller urls, or prove every future url generation. In
particular, ambiguities involving route names shared between a module table
and a claim remain generation-time failures.
