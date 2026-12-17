<?php

declare(strict_types=1);

namespace Kaly\Benchmarks;

use Kaly\Core\App;
use Kaly\Http\Middleware\FileServer;
use Kaly\Http\Middleware\PreventSensitivePathAccess;
use RuntimeException;

function cycle(App $app): int
{
    $start = hrtime(true);
    $app->run();
    return hrtime(true) - $start;
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
require __DIR__ . '/PayloadController.php';
$case = $argv[1] ?? 'text';
$count = (int) ($argv[2] ?? 501);
if ($count < 1) {
    throw new RuntimeException('Expected a positive request count');
}
[$method, $path, $status, $expected] = match ($case) {
    'text', 'files' => ['GET', '/simple-module', 200, 'hello world'],
    'json' => ['GET', '/payload', 200, '{"ok":true,"items":[1,2,3]}'],
    'html' => ['GET', '/', 200, '<h1>hello from index</h1>'],
    'head' => ['HEAD', '/', 200, ''],
    'missing' => ['GET', '/no-such-controller/no-such-action', 404, ''],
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
$app = App::default($root . '/demos/app', false)
    ->debug(false)
    ->errorHandling(false);
if ($case === 'files') {
    $app->middleware()->incoming(FileServer::class, priority: -100)->incoming(PreventSensitivePathAccess::class);
}
$app->boot();
$times = [];
ob_start();
for ($i = 0; $i <= $count; $i++) {
    header_remove();
    // Keep cold autoloading outside the cycle() subtree in Zendtop.
    if ($i === 0) {
        $app->run();
    } else {
        $times[] = cycle($app);
    }
    $body = (string) ob_get_contents();
    ob_clean();
    if (http_response_code() !== $status || !str_starts_with($body, $expected) || ($method === 'HEAD' && $body !== '')) {
        throw new RuntimeException("Unexpected response for {$case} (" . http_response_code() . ')');
    }
}
ob_end_clean();
sort($times);
printf("%s %d requests, %d bytes, median %.3f us\n", $case, $count, strlen($body), $times[intdiv($count, 2)] / 1000);
