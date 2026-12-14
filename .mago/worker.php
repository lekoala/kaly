<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

$architecture = false;
if (in_array('--architecture', $argv, true)) {
    $architecture = new Kaly\Mago\Architecture\ArchitecturePolicy(sourceCategories: [
        'test-support' => ['src/Test/'],
        'test' => ['tests/'],
        'production' => ['src/', 'demos/', 'bin/', 'consumer-proof/', 'scaffold/', 'tools/'],
    ], testSourceCategories: ['test-support', 'test']);
}

(new Mago\Sdk\Worker(Kaly\Mago\KalyExtension::create(analyzerPlugins: [], architecture: $architecture)))->run();
