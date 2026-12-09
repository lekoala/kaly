<?php

declare(strict_types=1);

use Kaly\Util\Args;

require_once dirname(__DIR__) . '/vendor/autoload.php';

$args = Args::cli($argv, description: {{description}});

/** @var \Kaly\Core\App $app */
$app = require dirname(__DIR__) . '/bootstrap.php';
$app->boot();

// Your script goes here.
