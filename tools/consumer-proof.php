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
 * @return array{int,string,string}
 */
function runCommandCapture(array $command, string $cwd): array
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
        return [$exit, is_string($stdout) ? $stdout : '', is_string($stderr) ? $stderr : ''];
    } finally {
        if (is_file($stdoutFile)) {
            unlink($stdoutFile);
        }
        if (is_file($stderrFile)) {
            unlink($stderrFile);
        }
    }
}

/**
 * @param list<string> $command
 */
function runCommand(array $command, string $cwd): string
{
    [$exit, $stdout, $stderr] = runCommandCapture($command, $cwd);
    if ($stdout !== '') {
        fwrite(STDOUT, $stdout);
    }
    if ($exit !== 0) {
        if ($stderr !== '') {
            fwrite(STDERR, $stderr);
        }
        throw new RuntimeException('Command failed with exit code ' . $exit . ': ' . implode(' ', $command));
    }
    return $stdout;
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

/**
 * Create an isolated consumer project using the current checkout as a path repository.
 */
function createScaffoldProject(string $root, string $consumer): string
{
    $directory = sys_get_temp_dir() . '/kaly-scaffold-proof-' . bin2hex(random_bytes(6));
    if (!mkdir($directory, 0o777, true)) {
        throw new RuntimeException('Failed to create the scaffold consumer directory');
    }

    $composer = file_get_contents($consumer . '/composer.json');
    if (!is_string($composer)) {
        throw new RuntimeException('Failed to read the consumer composer.json');
    }
    $data = json_decode($composer, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data) || !isset($data['repositories'][0]) || !is_array($data['repositories'][0])) {
        throw new RuntimeException('The consumer composer.json does not contain the expected path repository');
    }
    $data['repositories'][0]['url'] = $root;
    file_put_contents($directory . '/composer.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    return $directory;
}

function proveScaffoldedApplication(string $root, string $consumer): void
{
    $directory = createScaffoldProject($root, $consumer);
    try {
        runCommand([
            'composer',
            'update',
            '--no-dev',
            '--no-interaction',
            '--no-progress',
            '--prefer-dist',
            '--optimize-autoloader',
            '--no-audit',
        ], $directory);
        $initOutput = runCommand([PHP_BINARY, $directory . '/vendor/bin/kaly', 'init'], $directory);
        $blogOutput = runCommand([PHP_BINARY, $directory . '/vendor/bin/kaly', 'make:module', 'Blog'], $directory);
        $contentHubOutput = runCommand([PHP_BINARY, $directory . '/vendor/bin/kaly', 'make:module', 'content-hub'], $directory);
        $scriptOutput = runCommand([
            PHP_BINARY,
            $directory . '/vendor/bin/kaly',
            'make:script',
            'db:seed',
            '--description=Populate the database with demo content',
        ], $directory);
        if (
            !str_contains($initOutput, 'php -S 127.0.0.1:8000 -t public public/index.php')
            || !str_contains($initOutput, 'Edit modules/App/src/Controller/IndexController.php to change the home page')
            || !str_contains($blogOutput, 'It answers GET /blog by convention')
            || !str_contains($contentHubOutput, 'It answers GET /content-hub by convention')
            || !str_contains($scriptOutput, 'Edit bin/db-seed.php')
            || !str_contains($scriptOutput, 'php bin/db-seed.php --help')
            || !str_contains($scriptOutput, "php bin/db-seed.php\n")
        ) {
            throw new RuntimeException('Scaffolding commands must print executable next actions');
        }

        $configFile = $directory . '/modules/App/config.php';
        $config = file_get_contents($configFile);
        if (!is_string($config)) {
            throw new RuntimeException('Failed to read the generated App module configuration');
        }
        $config = str_replace(
            "use Kaly\Core\ModuleConfig;\n",
            "use Kaly\Core\ModuleConfig;\nuse Kaly\Di\Definitions;\nuse Kaly\Tpl\ViewEngine;\n",
            $config,
            $useReplacements,
        );
        $config = str_replace(
            "return static function (ModuleConfig \$module): void {\n",
            "return static function (ModuleConfig \$module, Definitions \$di): void {\n"
            . "    \$di->callback(\n"
            . "        ViewEngine::class,\n"
            . "        static fn(ViewEngine \$view) => \$view->autoDocblock(),\n"
            . "    );\n",
            $config,
            $callbackReplacements,
        );
        if ($useReplacements !== 1 || $callbackReplacements !== 1) {
            throw new RuntimeException('The generated App module configuration must demonstrate a ViewEngine callback');
        }
        file_put_contents($configFile, $config);

        file_put_contents($directory . '/modules/App/src/Controller/IndexController.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            namespace App\Controller;

            use Kaly\View\View;

            final class IndexController
            {
                public function index(): View
                {
                    return View::of('proof', ['proofMessage' => 'consumer']);
                }
            }
            PHP);

        $templateDir = $directory . '/modules/App/templates';
        if (!is_dir($templateDir) && !mkdir($templateDir, 0o777, true)) {
            throw new RuntimeException('Failed to create the consumer template directory');
        }
        $templateFile = $templateDir . '/proof.phtml';
        file_put_contents($templateFile, 'Proof <?= $v->e($proofMessage) ?>');

        $scriptFile = $directory . '/bin/db-seed.php';
        $script = file_get_contents($scriptFile);
        if (!is_string($script) || !str_contains($script, '/** @var \\Kaly\\Core\\App $app */')) {
            throw new RuntimeException('The generated script must carry the fully qualified bootstrap annotation');
        }
        $scriptWithContract = str_replace(
            "Args::cli(\$argv, description: 'Populate the database with demo content');",
            "\$args = Args::cli(\n"
            . "    \$argv,\n"
            . "    flags: ['force' => 'Required because this operation destroys data'],\n"
            . "    values: ['format' => 'Output format'],\n"
            . "    description: 'Populate the database with demo content',\n"
            . ');',
            $script,
        );
        if ($scriptWithContract === $script) {
            throw new RuntimeException('The generated script must demonstrate editable argument declarations');
        }
        $script = $scriptWithContract;
        $script .=
            "\$paths = \$app->container()->get(\\Kaly\\Core\\Paths::class);\n"
            . "if (!\$paths instanceof \\Kaly\\Core\\Paths) {\n"
            . "    throw new RuntimeException('The generated script must resolve a typed application service');\n"
            . "}\n";
        $forceCheck =
            "if (!\$args->flag('force')) {\n"
            . "    fwrite(STDERR, \"Refusing to run without --force\\n\");\n"
            . "    exit(2);\n"
            . "}\n\n";
        $script = str_replace('/** @var \\Kaly\\Core\\App $app */', $forceCheck . '/** @var \\Kaly\\Core\\App $app */', $script);
        if (!str_contains($script, $forceCheck)) {
            throw new RuntimeException('The generated script must remain editable for confirmation flags');
        }
        file_put_contents($scriptFile, $script);
        runCommand([PHP_BINARY, 'bin/db-seed.php', '--force'], $directory);

        $composerJson = (string) file_get_contents($directory . '/composer.json');
        $composerData = json_decode($composerJson, true, 512, JSON_THROW_ON_ERROR);
        if (
            !is_array($composerData)
            || array_key_exists('scripts', $composerData)
            || array_key_exists('scripts-descriptions', $composerData)
        ) {
            throw new RuntimeException('Scaffolding must not register Composer script metadata');
        }
        $directHelp = runCommand([PHP_BINARY, 'bin/db-seed.php', '--help'], $directory);
        if (
            !str_contains($directHelp, 'Populate the database with demo content')
            || !str_contains($directHelp, '--help')
            || !str_contains($directHelp, '--format <format>')
        ) {
            throw new RuntimeException('Direct script help must be self-documenting');
        }
        [$unknownExit, , $unknownError] = runCommandCapture([PHP_BINARY, 'bin/db-seed.php', '--unknown'], $directory);
        if ($unknownExit !== 2 || !str_contains($unknownError, 'Unknown option --unknown')) {
            throw new RuntimeException('Unknown script arguments must be rejected clearly');
        }
        [$missingExit, , $missingError] = runCommandCapture([PHP_BINARY, 'bin/db-seed.php', '--format'], $directory);
        if ($missingExit !== 2 || !str_contains($missingError, 'Option --format requires a value')) {
            throw new RuntimeException('Missing script option values must be rejected clearly');
        }
        [$forceExit, , $forceError] = runCommandCapture([PHP_BINARY, 'bin/db-seed.php'], $directory);
        if ($forceExit !== 2 || !str_contains($forceError, 'Refusing to run without --force')) {
            throw new RuntimeException('Destructive script operations must enforce explicit confirmation flags');
        }

        $proof = <<<'PHP'
            <?php

            declare(strict_types=1);

            use Kaly\Core\App;
            use Nyholm\Psr7\ServerRequest;

            require __DIR__ . '/vendor/autoload.php';

            function scaffoldCheck(bool $condition, string $message): void
            {
                if (!$condition) {
                    throw new RuntimeException($message);
                }
            }

            $app = require __DIR__ . '/bootstrap.php';
            scaffoldCheck($app instanceof App, 'The scaffolded bootstrap must return an app');
            $app->debug(true);

            $home = $app->handle(new ServerRequest('GET', '/'));
            scaffoldCheck($home->getStatusCode() === 200, 'The scaffolded home page must return 200');
            scaffoldCheck((string) $home->getBody() === 'Proof consumer', 'The scaffolded home page must render through the default renderer');

            $templateProof = file_get_contents(__DIR__ . '/modules/App/templates/proof.phtml');
            scaffoldCheck(is_string($templateProof), 'The rendered template must remain readable');
            scaffoldCheck(str_contains($templateProof, '@kaly-template'), 'The ViewEngine callback must enable managed template docblocks');
            scaffoldCheck(str_contains($templateProof, '@var string $proofMessage'), 'The managed docblock must describe the render data');

            $blog = $app->handle(new ServerRequest('GET', '/blog'));
            scaffoldCheck($blog->getStatusCode() === 200, 'The scaffolded Blog module must return 200');
            scaffoldCheck(trim((string) $blog->getBody()) === 'Blog', 'The scaffolded Blog module must use its generated controller');

            $contentHub = $app->handle(new ServerRequest('GET', '/content-hub'));
            scaffoldCheck($contentHub->getStatusCode() === 200, 'The scaffolded content-hub module must return 200');
            scaffoldCheck(trim((string) $contentHub->getBody()) === 'content-hub', 'The scaffolded content-hub module must use its generated controller');

            fwrite(STDOUT, "Scaffolded consumer proof passed\n");
            PHP;
        file_put_contents($directory . '/prove-scaffold.php', $proof);
        runCommand([PHP_BINARY, $directory . '/prove-scaffold.php'], $directory);

        file_put_contents($directory . '/bootstrap.php', "<?php throw new RuntimeException('BOOTSTRAP-MUST-NOT-RUN');\n");
        $brokenHelp = runCommand([PHP_BINARY, 'bin/db-seed.php', '--help'], $directory);
        if (!str_contains($brokenHelp, 'Usage:')) {
            throw new RuntimeException('Script help must not construct or boot the application');
        }
    } finally {
        removeDirectory($directory);
    }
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
    proveScaffoldedApplication($root, $consumer);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}
