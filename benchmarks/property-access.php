<?php

declare(strict_types=1);

use Kaly\Core\HttpContext;
use Kaly\Core\HttpCycle;
use Kaly\Router\Route;
use Nyholm\Psr7\ServerRequest;

require dirname(__DIR__) . '/vendor/autoload.php';

/**
 * Compare access shapes used by HttpContext: a legacy accessor method, a
 * stored property, a strict virtual hook, a memoized lazy hook and a derived
 * hook. Run with OPcache enabled and disabled:
 *
 *   php benchmarks/property-access.php 1000000
 *   php -d opcache.enable_cli=1 benchmarks/property-access.php 1000000
 */

final class LegacyAccessor
{
    public function __construct(
        private readonly ServerRequest $request,
    ) {}

    public function request(): ServerRequest
    {
        return $this->request;
    }
}

$iterations = (int) ($argv[1] ?? 1_000_000);
$request = new ServerRequest('GET', '/', [], null, '1.1', ['REMOTE_ADDR' => '10.0.0.1']);
$legacy = new LegacyAccessor($request);
$ctx = new HttpContext($request);
$ctx->useLocale('en');
$cycle = new HttpCycle($request);
$cycle->useRoute(new Route(controller: stdClass::class, module: 'Bench'));
$cycle->auth;

$measure = static function (Closure $read) use ($iterations): float {
    // Warm the loop and the target hook before measuring.
    for ($i = 0; $i < 1000; $i++) {
        $read();
    }
    $start = hrtime(true);
    for ($i = 0; $i < $iterations; $i++) {
        $read();
    }
    return (hrtime(true) - $start) / $iterations;
};

$cases = [
    'accessor method (legacy)' => fn() => $legacy->request(),
    'stored property' => fn() => $ctx->request,
    'strict virtual hook' => fn() => $cycle->route,
    'memoized lazy hook (warm)' => fn() => $cycle->auth,
    'derived hook (clientIp)' => fn() => $ctx->clientIp,
];

$cold = static function (int $count): float {
    $contexts = [];
    for ($i = 0; $i < $count; $i++) {
        $contexts[] = new HttpContext(new ServerRequest('GET', '/'));
    }
    $start = hrtime(true);
    foreach ($contexts as $context) {
        $context->auth;
    }
    return (hrtime(true) - $start) / $count;
};

echo 'PHP ' . PHP_VERSION . ', opcache CLI ' . (ini_get('opcache.enable_cli') ? 'on' : 'off') . "\n";
printf("%-32s %10s\n", 'case', 'ns/read');
foreach ($cases as $name => $read) {
    printf("%-32s %10.1f\n", $name, $measure($read));
}
printf("%-32s %10.1f\n", 'memoized lazy hook (first)', $cold(min($iterations, 100_000)));
