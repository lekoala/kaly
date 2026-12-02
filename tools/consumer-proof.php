<?php

declare(strict_types=1);

/**
 * Install the consumer fixture as its own Composer project, then execute it
 * with PHP assertions disabled. The proof uses only the consumer autoloader:
 * the development dependencies of the Kaly checkout, PHPUnit included, are
 * outside its dependency tree.
 */

/**
 * @param list<string> $command
 */
function runCommand(array $command, string $cwd): void
{
    $stdoutFile = tempnam(sys_get_temp_dir(), 'kaly-consumer-stdout');
    $stderrFile = tempnam(sys_get_temp_dir(), 'kaly-consumer-stderr');
    if (!is_string($stdoutFile) || !is_string($stderrFile)) {
        throw new RuntimeException('Failed to create the process output files');
    }

    try {
        $process = proc_open(
            $command,
            [
                0 => ['pipe', 'r'],
                1 => ['file', $stdoutFile, 'w'],
                2 => ['file', $stderrFile, 'w'],
            ],
            $pipes,
            $cwd,
        );
        if (!is_resource($process)) {
            throw new RuntimeException('Failed to start: ' . implode(' ', $command));
        }
        fclose($pipes[0]);
        $exit = proc_close($process);

        $stdout = file_get_contents($stdoutFile);
        $stderr = file_get_contents($stderrFile);
        if (is_string($stdout) && $stdout !== '') {
            fwrite(STDOUT, $stdout);
        }
        if ($exit !== 0) {
            if (is_string($stderr) && $stderr !== '') {
                fwrite(STDERR, $stderr);
            }
            throw new RuntimeException('Command failed with exit code ' . $exit . ': ' . implode(' ', $command));
        }
    } finally {
        if (is_file($stdoutFile)) {
            unlink($stdoutFile);
        }
        if (is_file($stderrFile)) {
            unlink($stderrFile);
        }
    }
}

function removeDirectory(string $directory): void
{
    if (is_link($directory)) {
        unlink($directory);
        return;
    }
    if (!is_dir($directory)) {
        return;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($iterator as $item) {
        $path = $item->getPathname();
        if ($item->isDir() && !$item->isLink()) {
            rmdir($path);
        } else {
            unlink($path);
        }
    }
    rmdir($directory);
}

$root = dirname(__DIR__);
$consumer = $root . '/consumer-proof';

try {
    removeDirectory($consumer . '/vendor');
    $lock = $consumer . '/composer.lock';
    if (is_file($lock)) {
        unlink($lock);
    }

    runCommand([
        'composer',
        'update',
        '--no-dev',
        '--no-interaction',
        '--no-progress',
        '--prefer-dist',
        '--optimize-autoloader',
        '--no-audit',
    ], $consumer);
    runCommand([
        PHP_BINARY,
        '-d',
        'zend.assertions=-1',
        'prove.php',
    ], $consumer);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}
