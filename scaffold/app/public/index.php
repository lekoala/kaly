<?php

declare(strict_types=1);

use Kaly\Http\Middleware\FileServer;
use Kaly\Http\Middleware\PreventSensitivePathAccess;

/** @var \Kaly\Core\App $app */
$app = require dirname(__DIR__) . '/bootstrap.php';

if (PHP_SAPI === 'cli-server') {
    $app->middleware()
        ->incoming(FileServer::class, priority: -100)
        ->incoming(PreventSensitivePathAccess::class);
}

$app->run();
