<?php

declare(strict_types=1);

use Kaly\Util\Args;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

/** @var list<string> $argv */
$args = Args::cli(
    $argv,
    flags: ['force' => 'Allow destructive operations'],
    values: ['format' => 'Output format'],
    positionals: [
        'source' => 'Source file',
        'destination' => 'Destination directory',
    ],
    description: 'Import an archive',
);

echo "BOOTED\n";
echo 'force=' . ($args->flag('force') ? 'yes' : 'no') . "\n";
echo 'format=' . ($args->value('format') ?? 'null') . "\n";
echo 'source=' . $args->positional('source') . "\n";
echo 'destination=' . $args->positional('destination') . "\n";
