<?php

declare(strict_types=1);

use Kaly\Util\Args;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

/** @var list<string> $argv */
Args::cli($argv, flags: ['--invalid'], description: 'Invalid declaration');
