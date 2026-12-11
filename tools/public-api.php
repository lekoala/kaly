<?php

declare(strict_types=1);

use Kaly\Tests\Contract\PublicApiSnapshot;

require dirname(__DIR__) . '/vendor/autoload.php';

$root = dirname(__DIR__);
$fixture = $root . '/tests/Contract/fixtures/public-api.json';
$snapshot = PublicApiSnapshot::json($root . '/src');

if (in_array('--dump', $argv, true)) {
    $directory = dirname($fixture);
    if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
        fwrite(STDERR, "Cannot create '{$directory}'\n");
        exit(1);
    }
    file_put_contents($fixture, $snapshot);
    fwrite(STDOUT, "Public API snapshot written to {$fixture}\n");
    exit(0);
}

if (!is_file($fixture)) {
    fwrite(STDERR, "Missing public API snapshot: run `php tools/public-api.php --dump`\n");
    exit(1);
}

if (file_get_contents($fixture) !== $snapshot) {
    fwrite(STDERR, "The public API differs from the committed snapshot: review the diff, then run `php tools/public-api.php --dump`\n");
    exit(1);
}

fwrite(STDOUT, "Public API snapshot is up to date\n");
