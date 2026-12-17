<?php

declare(strict_types=1);

namespace Kaly\Benchmarks;

use Kaly\Core\App;
use Kaly\Http\Middleware\FileServer;
use Kaly\Http\Middleware\PreventSensitivePathAccess;
use Nyholm\Psr7\ServerRequest;
use RuntimeException;

function cycle(App $app): int
{
    $start = hrtime(true);
    $app->run();
    return hrtime(true) - $start;
}

require __DIR__ . '/median.php';
$root = dirname(__DIR__);
$loader = require $root . '/vendor/autoload.php';
if (isset($argv[4])) {
    $loader->setPsr4('Kaly\\', $argv[4]);
}
require __DIR__ . '/PayloadController.php';
$case = $argv[1] ?? 'text';
$count = (int) ($argv[2] ?? 501);
$mode = $argv[3] ?? 'sapi';
if ($count < 1 || !in_array($mode, ['sapi', 'handler'], true)) {
    throw new RuntimeException('Expected a positive request count and either sapi or handler');
}
[$method, $path, $status, $expected] = match ($case) {
    'text', 'files' => ['GET', '/simple-module', 200, 'hello world'],
    'json' => ['GET', '/payload', 200, '{"ok":true,"items":[1,2,3]}'],
    'html' => ['GET', '/', 200, '<h1>hello from index</h1>'],
    'head' => ['HEAD', '/', 200, ''],
    'missing' => ['GET', '/no-such-controller/no-such-action', 404, 'Not Found'],
    'mixed' => ['GET', '/fr/catalogue/item', 200, 'fr'],
    'owned' => ['GET', '/fr/catalogue/item/detail/book', 404, 'Not Found'],
    'explicit' => ['GET', '/fr/catalogue/produit/book', 200, 'book'],
    'form' => ['POST', '/fr/catalogue/item/save', 200, 'Ada'],
    'links' => ['GET', '/fr/catalogue/item/links', 200, '/fr/catalogue/produit/item-0?page=0'],
    default => throw new RuntimeException('Unknown HTTP benchmark case'),
};
$_SERVER = [
    'REQUEST_METHOD' => $method,
    'REQUEST_URI' => $path,
    'SERVER_PROTOCOL' => 'HTTP/1.1',
    'HTTP_HOST' => 'localhost',
    'HTTP_USER_AGENT' => 'Kaly benchmark',
    'HTTP_ACCEPT' => $case === 'json' ? 'application/json' : 'text/html',
    'HTTP_ACCEPT_LANGUAGE' => 'en-US,en;q=0.9',
    'REMOTE_ADDR' => '127.0.0.1',
];
$_POST = $_GET = $_FILES = $_COOKIE = [];
if ($case === 'form') {
    $_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded';
    $_POST = ['name' => 'Ada'];
}
$catalog = str_starts_with($path, '/fr/');
$start = hrtime(true);
$app = App::default($catalog ? __DIR__ . '/site' : $root . '/demos/app', false)
    ->debug(false)
    ->errorHandling(false);
if ($catalog) {
    $app->locales(['en', 'fr']);
}
if ($case === 'files') {
    $app->middleware()->incoming(FileServer::class, priority: -100)->incoming(PreventSensitivePathAccess::class);
}
$app->boot();
$boot = hrtime(true) - $start;
ob_start();
$start = hrtime(true);
$app->run();
$cold = $boot + hrtime(true) - $start;
$body = (string) ob_get_clean();
if (http_response_code() !== $status || !str_starts_with($body, $expected) || ($method === 'HEAD' && $body !== '')) {
    throw new RuntimeException("Unexpected response for {$case} (" . http_response_code() . '): ' . substr($body, 0, 60));
}

// Reuse only the immutable input. CLI cannot list emitted headers, so compare
// the PSR-7 headers on the handler path as well as the actual emitted bytes.
$request = new ServerRequest(
    $method,
    'http://localhost' . $path,
    [
        'Accept' => $_SERVER['HTTP_ACCEPT'],
        'Accept-Language' => $_SERVER['HTTP_ACCEPT_LANGUAGE'],
        'User-Agent' => $_SERVER['HTTP_USER_AGENT'],
    ],
    null,
    '1.1',
    $_SERVER,
);
if ($case === 'form') {
    $request = $request->withHeader('Content-Type', $_SERVER['CONTENT_TYPE'])->withParsedBody($_POST);
}
$reference = $app->handle($request);
$headers = $reference->getHeaders();
if ($reference->getStatusCode() !== $status || (string) $reference->getBody() !== $body) {
    throw new RuntimeException("Handler and SAPI differ for {$case}");
}
$times = [];
ob_start();
for ($i = 0; $i < $count; $i++) {
    if ($mode === 'handler') {
        $start = hrtime(true);
        $response = $app->handle($request);
        $times[] = hrtime(true) - $start;
        $valid = $response->getStatusCode() === $status && $response->getHeaders() === $headers && (string) $response->getBody() === $body;
        unset($response);
    } else {
        header_remove();
        $times[] = cycle($app);
        $valid = http_response_code() === $status && ob_get_contents() === $body;
        ob_clean();
    }
    if (!$valid) {
        throw new RuntimeException("Response changed for {$case} at iteration {$i}");
    }
}
ob_end_clean();
if (isset($argv[4])) {
    echo json_encode([
        'boot' => $boot,
        'cold' => $cold,
        'samples' => $times,
        'response' => hash('sha256', serialize([$status, $headers, $body])),
        'runtime' => [
            PHP_VERSION,
            PHP_SAPI,
            ini_get('zend.assertions'),
            ini_get('opcache.enable_cli'),
            ini_get('opcache.jit'),
            $app->isDebug(),
        ],
    ], JSON_THROW_ON_ERROR);
    exit();
}
printf("%s %s %d requests, %d bytes, median %.3f us\n", $case, $mode, $count, strlen($body), median($times) / 1000);
