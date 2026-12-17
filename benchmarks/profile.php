<?php

declare(strict_types=1);

use Kaly\Core\App;
use Kaly\Http\Middleware\FileServer;
use Kaly\Http\Middleware\PreventSensitivePathAccess;
use Nyholm\Psr7\ServerRequest;

use function Kaly\Benchmarks\median;

// Profile a whole request in this process so Zendtop observes the application.
require __DIR__ . '/median.php';
$root = dirname(__DIR__);
$demo = $argv[1] ?? 'demos/app';
$path = $argv[2] ?? '/';
$policy = $argv[3] ?? 'on';
$count = (int) ($argv[4] ?? 1);
if (!in_array($policy, ['on', 'off'], true) || $count < 1) {
    throw new InvalidArgumentException('Expected on or off and a positive request count');
}

if ($demo === 'demos/app') {
    require $root . '/vendor/autoload.php';
    $build = static function () use ($root): App {
        $app = App::default($root . '/demos/app', false);
        $app->middleware()->incoming(FileServer::class, priority: -100)->incoming(PreventSensitivePathAccess::class);
        return $app;
    };
} else {
    $base = realpath($demo) ?: throw new InvalidArgumentException('Unknown demo directory');
    $loader = require $base . '/vendor/autoload.php';
    // Keep the witness application's dependencies and replace only Kaly and DI.
    $loader->setPsr4('Kaly\\', $root . '/src');
    $loader->setPsr4('Kaly\\Di\\', $root . '/vendor/lekoala/kaly-di/src');
    $build = static fn(): App => require $base . '/bootstrap.php';
}

$classes = count(get_declared_classes());
$memory = memory_get_usage();
$start = hrtime(true);
$app = $build()
    ->errorHandling(false)
    ->eagerAssertions($policy === 'on')
    ->boot();
$boot = (hrtime(true) - $start) / 1e6;
$retained = memory_get_usage() - $memory;
$loaded = count(get_declared_classes()) - $classes;
$times = [];
for ($i = 0; $i < $count; $i++) {
    $start = hrtime(true);
    $response = $app->handle(new ServerRequest('GET', 'http://localhost' . $path));
    $times[] = (hrtime(true) - $start) / 1e6;
    if ($response->getStatusCode() !== 200) {
        throw new RuntimeException("GET {$path} returned HTTP {$response->getStatusCode()}");
    }
}
$first = array_shift($times);
echo
    json_encode([
        'path' => $path,
        'eager' => $policy,
        'zend.assertions' => ini_get('zend.assertions'),
        'boot_ms' => $boot,
        'boot_classes' => $loaded,
        'boot_bytes' => $retained,
        'first_ms' => $first,
        'warm_median_ms' => median($times),
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
    "\n";
