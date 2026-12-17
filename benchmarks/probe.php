<?php

declare(strict_types=1);

use Catalog\Controller\ArchiveController;
use Catalog\Controller\ItemController;
use Kaly\Core\App;
use Kaly\Http\ServerRequestFromGlobals;
use Kaly\I18n\LocaleResolver;
use Kaly\Router\RouterInterface;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;

$loader = require dirname(__DIR__) . '/vendor/autoload.php';
if (isset($argv[3])) {
    $loader->setPsr4('Kaly\\', $argv[3]);
}
$group = $argv[1] ?? 'locale';
$repeats = (int) ($argv[2] ?? 501);
$jobs = [];
if ($group === 'locale') {
    $resolver = new LocaleResolver('en', ['en', 'fr_BE', 'nl', 'de']);
    foreach ([
        'missing' => null,
        'single' => 'nl',
        'weighted' => 'it;q=0.8, de;q=0.9, nl;q=0.7, en;q=0.4',
        'regional' => 'fr-BE, fr;q=0.8',
        'refusal' => 'en;q=0,fr;q=0,*;q=0.7',
        'unsupported' => 'es, it;q=0.4',
        'route' => 'en',
        'middleware' => 'en',
    ] as $key => $language) {
        $request = new ServerRequest('GET', '/', $language === null ? [] : ['Accept-Language' => $language]);
        if ($key === 'middleware') {
            $request = $request->withAttribute(LocaleResolver::ATTR_LOCALE_REQUEST, 'fr-be');
        }
        $route = $key === 'route' ? 'fr-BE' : null;
        $jobs[$key] = static fn() => $resolver->resolve($request, $route);
    }
} elseif ($group === 'urls') {
    $app = App::default(__DIR__ . '/site', false)
        ->locales(['en', 'fr'])
        ->boot();
    $router = $app->container()->get(RouterInterface::class);
    foreach ([1, 10, 50, 200] as $count) {
        foreach (['named', 'conventional', 'mixed'] as $kind) {
            $jobs[$kind . $count] = static function () use ($router, $kind, $count): array {
                $urls = [];
                for ($i = 0; $i < $count; $i++) {
                    $slug = "café {$i}";
                    $locale = ($i % 2) === 0 ? 'fr' : 'en';
                    $urls[] = match ($kind === 'mixed' ? $i % 3 : $kind) {
                        'named', 0 => $router->url('catalog:detail', ['slug' => $slug, 'page' => $i], $locale),
                        'conventional', 1 => $router->urlFor([ItemController::class, 'editGet'], [$slug], $locale),
                        2 => $router->urlFor([ArchiveController::class, 'index'], [], $locale),
                    };
                }
                return $urls;
            };
        }
    }
} elseif ($group === 'request') {
    $factory = new Psr17Factory();
    $builder = new ServerRequestFromGlobals($factory, $factory, $factory, $factory);
    foreach (['get', 'query', 'json', 'form', 'multipart', 'browser'] as $kind) {
        $server = ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/items', 'HTTP_HOST' => 'example.test'];
        $query = $post = $cookies = $files = [];
        if ($kind === 'query') {
            $server['REQUEST_URI'] .= '?page=2';
            $query = ['page' => '2'];
        } elseif ($kind === 'browser') {
            $server += [
                'SERVER_PROTOCOL' => 'HTTP/1.1',
                'HTTPS' => 'on',
                'SERVER_PORT' => '443',
                'REMOTE_ADDR' => '127.0.0.1',
                'SCRIPT_NAME' => '/index.php',
                'DOCUMENT_ROOT' => '/srv/public',
                'HTTP_ACCEPT' => 'text/html',
                'HTTP_ACCEPT_LANGUAGE' => 'en-US,en;q=0.9',
                'HTTP_ACCEPT_ENCODING' => 'gzip, br',
                'HTTP_USER_AGENT' => 'Mozilla/5.0',
                'HTTP_CONNECTION' => 'keep-alive',
                'HTTP_REFERER' => 'https://example.test/',
                'HTTP_SEC_FETCH_DEST' => 'document',
                'HTTP_SEC_FETCH_MODE' => 'navigate',
                'HTTP_SEC_FETCH_SITE' => 'same-origin',
                'HTTP_CACHE_CONTROL' => 'no-cache',
                'HTTP_UPGRADE_INSECURE_REQUESTS' => '1',
                'HTTP_COOKIE' => 'theme=dark',
            ];
            $cookies = ['theme' => 'dark'];
        } elseif ($kind !== 'get') {
            $server['REQUEST_METHOD'] = 'POST';
            $server['CONTENT_TYPE'] = match ($kind) {
                'json' => 'application/json',
                'form' => 'application/x-www-form-urlencoded',
                'multipart' => 'multipart/form-data; boundary=example',
            };
            if ($kind !== 'json') {
                $post = ['name' => 'Ada'];
            }
            if ($kind === 'multipart') {
                $files['photo'] = ['tmp_name' => __FILE__, 'name' => 'sample.txt', 'error' => UPLOAD_ERR_OK, 'size' => filesize(__FILE__)];
            }
        }
        $body = $kind === 'json' ? 'data://text/plain,%7B%22id%22%3A1%7D' : 'php://input';
        $jobs[$kind] = static fn() => $builder->create($server, $query, $post, $cookies, $files, $body);
    }
} else {
    throw new InvalidArgumentException('Unknown investigation group');
}
foreach ($jobs as $key => $job) {
    $value = $job();
    if ($value instanceof Psr\Http\Message\ServerRequestInterface) {
        $value = [
            (string) $value->getUri(),
            $value->getHeaders(),
            $value->getParsedBody(),
            array_keys($value->getUploadedFiles()),
            (string) $value->getBody(),
        ];
    }
    $samples = [];
    for ($i = 0; $i < $repeats; $i++) {
        $start = hrtime(true);
        $job();
        $samples[] = hrtime(true) - $start;
    }
    echo json_encode([$key, $samples, hash('sha256', serialize($value))], JSON_THROW_ON_ERROR), "\n";
}
