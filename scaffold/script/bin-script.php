<?php

declare(strict_types=1);

use Kaly\Ex;
use Kaly\Util\Args;

require_once dirname(__DIR__) . '/vendor/autoload.php';

try {
    $args = Args::parse(
        $argv,
        flags: [
            // 'force' => 'Required because this operation destroys data',
        ],
        values: [
            // 'format' => 'Output format',
        ],
        positionals: [
            // 'file' => 'Input file',
        ],
        description: {{description}},
    );
} catch (Ex $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(2);
}

if ($args->flag('help')) {
    fwrite(STDOUT, $args->usage());
    exit(0);
}

/** @var \Kaly\Core\App $app */
$app = require dirname(__DIR__) . '/bootstrap.php';
$app->boot();

// Your script goes here.
