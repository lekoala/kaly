<?php

declare(strict_types=1);

namespace Kaly\Scaffold;

use JsonException;
use Kaly\Ex;
use Kaly\Http\Psr17Discovery;
use Kaly\Util\Fs;
use Kaly\Util\Json;
use Kaly\Util\Str;
use stdClass;

/**
 * Creates the ordinary application files that materialize Kaly's conventions.
 *
 * The scaffolder never boots the application and never overwrites a different
 * existing file. It is development tooling: the generated code belongs to the
 * application once written.
 *
 * @internal Scaffolding plumbing, not an application API
 */
final class Scaffolder
{
    private const SERVE_SCRIPT = '@php -S 127.0.0.1:8000 -t public public/index.php';
    private const COMPOSER_DUMP_AUTOLOAD = 'composer dump-autoload --no-interaction --no-scripts';
    private const COMPOSER_SCRIPT_EVENTS = [
        'pre-install-cmd',
        'post-install-cmd',
        'pre-update-cmd',
        'post-update-cmd',
        'pre-status-cmd',
        'post-status-cmd',
        'pre-autoload-dump',
        'post-autoload-dump',
        'post-root-package-install',
        'post-create-project-cmd',
        'pre-archive-cmd',
        'post-archive-cmd',
    ];
    private const COMPOSER_COMMAND_NAMES = [
        'about',
        'archive',
        'audit',
        'browse',
        'bump',
        'cc',
        'check-platform-reqs',
        'clear-cache',
        'clearcache',
        'completion',
        'composer',
        'config',
        'create-project',
        'depends',
        'diagnose',
        'dump-autoload',
        'dumpautoload',
        'exec',
        'fund',
        'global',
        'help',
        'home',
        'i',
        'info',
        'init',
        'install',
        'licenses',
        'list',
        'outdated',
        'policy',
        'prohibits',
        'r',
        'reinstall',
        'remove',
        'repo',
        'repository',
        'require',
        'rm',
        'run',
        'run-script',
        'search',
        'self-update',
        'selfupdate',
        'show',
        'status',
        'suggests',
        'u',
        'uninstall',
        'update',
        'upgrade',
        'validate',
        'why',
        'why-not',
    ];

    private string $baseDir;

    public function __construct(
        string $baseDir,
        private bool $refreshAutoload = true,
    ) {
        $baseDir = Fs::dir($baseDir);
        if (!is_dir($baseDir)) {
            throw new Ex("Scaffold base directory '{$baseDir}' does not exist");
        }
        $this->baseDir = $baseDir;
    }

    public function planInit(): ScaffoldPlan
    {
        if (Psr17Discovery::find() === []) {
            throw new Ex('No PSR-7 implementation found: run composer require nyholm/psr7 before kaly init');
        }
        $this->assertDefaultVendorDir();

        $operations = [];
        $indexTemplate = $this->template('app/public/index.php');
        $legacyIndexTemplate = str_replace('/** @var \\Kaly\\Core\\App $app */' . "\n", '', $indexTemplate);
        foreach ([
            'bootstrap.php' => 'app/bootstrap.php',
            'public/index.php' => 'app/public/index.php',
            'modules/App/config.php' => 'app/modules/App/config.php',
            'modules/App/src/Controller/IndexController.php' => 'app/modules/App/src/Controller/IndexController.php',
            '.env' => 'app/env',
            '.env.local' => 'app/env.local',
        ] as $target => $template) {
            $content = $target === 'public/index.php' ? $indexTemplate : $this->template($template);
            $compatibleContents = $target === 'public/index.php' ? [$legacyIndexTemplate] : [];
            $this->addFileOperation($operations, $target, $content, $compatibleContents);
        }

        $this->addGitignoreOperation($operations);
        $this->addComposerOperations(
            $operations,
            ['App\\' => 'modules/App/src/'],
            [
                'serve' => ['Composer\\Config::disableProcessTimeout', self::SERVE_SCRIPT],
            ],
            [
                'serve' => 'Start the PHP development server',
            ],
        );

        return new ScaffoldPlan($operations);
    }

    public function planModule(string $module): ScaffoldPlan
    {
        $module = trim($module);
        if (preg_match('/^[A-Za-z][A-Za-z0-9]*(?:-[A-Za-z0-9]+)*$/D', $module) !== 1) {
            throw new Ex("Invalid module name '{$module}': use letters, numbers and dashes, starting with a letter");
        }
        if (str_contains($module, '-') && preg_match('/[A-Z]/', $module) === 1) {
            throw new Ex("Invalid module name '{$module}': use lowercase dash-separated names or PascalCase without dashes");
        }

        $this->assertModuleIdentityAvailable($module);

        $namespace = Str::camelize($module);
        $operations = [];
        $replacements = [
            '{{namespace}}' => $namespace,
            '{{module}}' => $module,
        ];
        $this->addFileOperation($operations, "modules/{$module}/config.php", $this->template('module/config.php', $replacements));
        $this->addFileOperation(
            $operations,
            "modules/{$module}/src/Controller/IndexController.php",
            $this->template('module/src/Controller/IndexController.php', $replacements),
        );
        $this->addComposerOperations($operations, [$namespace . '\\' => "modules/{$module}/src/"], []);

        return new ScaffoldPlan($operations);
    }

    public function planScript(string $script, string $description = ''): ScaffoldPlan
    {
        $script = trim($script);
        if (preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*(?::[a-z][a-z0-9]*(?:-[a-z0-9]+)*)*$/D', $script) !== 1) {
            throw new Ex(
                "Invalid script name '{$script}': use lowercase letters, numbers and dashes in colon-separated segments that start with a letter",
            );
        }
        if (in_array($script, self::COMPOSER_SCRIPT_EVENTS, true)) {
            throw new Ex("Invalid script name '{$script}': Composer reserves it as a script event");
        }
        if (in_array($script, self::COMPOSER_COMMAND_NAMES, true)) {
            throw new Ex("Invalid script name '{$script}': Composer already uses it as a command");
        }
        $this->assertComposerScriptAliasAvailable($script);
        $this->assertDefaultVendorDir();
        if (!is_file($this->absolute('bootstrap.php'))) {
            throw new Ex("Cannot scaffold script '{$script}': bootstrap.php is missing; run vendor/bin/kaly init first");
        }

        $fileBase = str_replace(':', '-', $script);
        if (preg_match('/^(?:con|prn|aux|nul|com[1-9]|lpt[1-9])$/D', $fileBase) === 1) {
            throw new Ex("Invalid script name '{$script}': '{$fileBase}' is a reserved filesystem name");
        }
        $file = $fileBase . '.php';
        $path = 'bin/' . $file;
        $this->assertScriptPathAvailable($script, $path);

        $description = trim($description);
        if ($description === '') {
            $description = 'Run the ' . $script . ' script';
        }

        $operations = [];
        $this->addFileOperation($operations, $path, $this->template('script/bin-script.php', [
            '{{description}}' => var_export($description, true),
        ]));
        $this->addComposerOperations($operations, [], [$script => '@php ' . $path], [$script => $description]);

        return new ScaffoldPlan($operations, false);
    }

    /**
     * Write the planned files. Returns implementation notes for the user.
     *
     * @param null|callable(ScaffoldOperation):void $onWrite
     * @return list<string>
     */
    public function apply(ScaffoldPlan $plan, bool $dryRun = false, ?callable $onWrite = null): array
    {
        foreach ($plan->operations as $operation) {
            $this->assertOperationWritable($operation);
        }
        if (!$dryRun) {
            foreach ($plan->operations as $operation) {
                $this->assertOperationWritable($operation);
                $filename = $this->absolute($operation->path);
                try {
                    Fs::putFile($filename, $operation->content);
                } catch (Ex $e) {
                    throw new Ex("Cannot write '{$operation->path}'", 0, $e);
                }
                if ($onWrite !== null) {
                    $onWrite($operation);
                }
            }
        }

        $notes = [];
        if ($this->refreshAutoload && $plan->refreshAutoload) {
            if ($dryRun) {
                $notes[] = 'Would run ' . self::COMPOSER_DUMP_AUTOLOAD;
            } else {
                $notes[] = $this->dumpComposerAutoload();
            }
        }
        return $notes;
    }

    private function assertOperationWritable(ScaffoldOperation $operation): void
    {
        $filename = $this->absolute($operation->path);
        if ($operation->action === ScaffoldOperation::CREATE) {
            if (is_link($filename)) {
                throw new Ex("Cannot create '{$operation->path}': a symbolic link already exists");
            }
            if (file_exists($filename)) {
                throw new Ex("Cannot create '{$operation->path}': the file already exists");
            }
        } else {
            if (is_link($filename)) {
                throw new Ex("Cannot update '{$operation->path}': a symbolic link already exists");
            }
            if (!is_file($filename)) {
                throw new Ex("Cannot update '{$operation->path}': the file does not exist");
            }
            if ($operation->originalContent !== null && Fs::getFile($filename) !== $operation->originalContent) {
                throw new Ex("Cannot update '{$operation->path}': it changed since scaffolding was planned");
            }
        }

        $parent = dirname(str_replace('\\', '/', $operation->path));
        if ($parent === '.') {
            return;
        }
        $current = $this->baseDir;
        foreach (explode('/', $parent) as $segment) {
            $current = Fs::join($current, $segment);
            if (is_link($current) && !file_exists($current)) {
                throw new Ex("Cannot scaffold '{$operation->path}': a dangling symbolic link blocks a parent directory");
            }
            if (file_exists($current) && !is_dir($current)) {
                throw new Ex("Cannot scaffold '{$operation->path}': a file blocks a parent directory");
            }
            if (!file_exists($current)) {
                break;
            }
        }
    }

    private function assertModuleIdentityAvailable(string $module): void
    {
        $id = Str::decamelize($module);
        $namespace = Str::camelize($module);
        $directories = glob($this->absolute('modules/*'), GLOB_ONLYDIR);
        if ($directories === false) {
            return;
        }
        foreach ($directories as $directory) {
            $existing = basename($directory);
            if ($existing === $module) {
                continue;
            }
            if (Str::decamelize($existing) === $id) {
                throw new Ex("Cannot scaffold module '{$module}': '{$existing}' already uses the module id '{$id}'");
            }
            $existingNamespace = Str::camelize($existing);
            if (strcasecmp($existingNamespace, $namespace) === 0) {
                throw new Ex("Cannot scaffold module '{$module}': '{$existing}' already uses the namespace '{$existingNamespace}'");
            }
        }
    }

    private function assertComposerScriptAliasAvailable(string $script): void
    {
        $data = $this->composerData();
        $aliases = $data->{'scripts-aliases'} ?? null;
        $scripts = $data->scripts ?? null;
        if (!$aliases instanceof stdClass || !$scripts instanceof stdClass) {
            return;
        }
        foreach (get_object_vars($aliases) as $target => $aliasList) {
            $target = (string) $target;
            if (property_exists($scripts, $target) && is_array($aliasList) && in_array($script, $aliasList, true)) {
                throw new Ex("Cannot scaffold script '{$script}': composer script '{$target}' already uses it as an alias");
            }
        }
    }

    private function assertScriptPathAvailable(string $script, string $path): void
    {
        $scripts = $this->composerData()->scripts ?? null;
        if (!$scripts instanceof stdClass) {
            return;
        }
        $modifiers = DIRECTORY_SEPARATOR === '\\' ? 'i' : '';
        $pathPatterns = ['~(?<![\\w/\\\\.-])(?:\\./)?' . preg_quote($path, '~') . '(?![\\w/\\\\.-])~' . $modifiers];
        if (DIRECTORY_SEPARATOR === '\\') {
            $windowsPath = str_replace('/', '\\', $path);
            $pathPatterns[] = '~(?<![\\w/\\\\.-])(?:\\.[\\/\\\\])?' . preg_quote($windowsPath, '~') . '(?![\\w/\\\\.-])~i';
        }
        $absolutePath = Fs::join($this->baseDir, $path);
        $absolutePaths = [$absolutePath];
        if (DIRECTORY_SEPARATOR === '\\') {
            $absolutePaths[] = str_replace('\\', '/', $absolutePath);
            $absolutePaths[] = str_replace('/', '\\', $absolutePath);
        }
        foreach (array_unique($absolutePaths) as $candidate) {
            $pathPatterns[] = '~(?<![\\w/\\\\.-])' . preg_quote($candidate, '~') . '(?![\\w/\\\\.-])~' . $modifiers;
        }

        foreach (get_object_vars($scripts) as $existing => $command) {
            $existing = (string) $existing;
            if ($existing === $script) {
                continue;
            }
            foreach ($this->composerCommandStrings($command) as $commandString) {
                foreach ($pathPatterns as $pathPattern) {
                    if (preg_match($pathPattern, $commandString) === 1) {
                        throw new Ex("Cannot scaffold script '{$script}': composer script '{$existing}' already uses '{$path}'");
                    }
                }
            }
        }
    }

    /**
     * @return list<string>
     */
    private function composerCommandStrings(mixed $command): array
    {
        if (is_string($command)) {
            return [$command];
        }
        if (!is_array($command)) {
            return [];
        }
        $strings = [];
        foreach ($command as $part) {
            array_push($strings, ...$this->composerCommandStrings($part));
        }
        return $strings;
    }

    /**
     * @param list<ScaffoldOperation> $operations
     * @param list<string> $compatibleContents
     */
    private function addFileOperation(array &$operations, string $path, string $content, array $compatibleContents = []): void
    {
        $filename = $this->absolute($path);
        if (is_link($filename)) {
            throw new Ex("Cannot scaffold '{$path}': a symbolic link already exists");
        }
        if (is_file($filename)) {
            $existingContent = Fs::getFile($filename);
            if ($existingContent === $content || in_array($existingContent, $compatibleContents, true)) {
                return;
            }
            throw new Ex("Cannot scaffold '{$path}': the file already exists with different content");
        }
        if (file_exists($filename)) {
            throw new Ex("Cannot scaffold '{$path}': a non-file entry already exists");
        }
        $operations[] = new ScaffoldOperation(ScaffoldOperation::CREATE, $path, $content);
    }

    /**
     * @param list<ScaffoldOperation> $operations
     */
    private function addGitignoreOperation(array &$operations): void
    {
        $wanted = ['/vendor/', '/data/', '.env.local'];
        $filename = $this->absolute('.gitignore');
        if (!file_exists($filename)) {
            $operations[] = new ScaffoldOperation(ScaffoldOperation::CREATE, '.gitignore', implode("\n", $wanted) . "\n");
            return;
        }
        if (is_link($filename)) {
            throw new Ex("Cannot scaffold '.gitignore': a symbolic link already exists");
        }
        if (!is_file($filename)) {
            throw new Ex("Cannot scaffold '.gitignore': a non-file entry already exists");
        }

        $current = Fs::getFile($filename);
        $lines = array_map(trim(...), explode("\n", str_replace("\r\n", "\n", $current)));
        $missing = [];
        foreach ($wanted as $line) {
            if (!in_array($line, $lines, true)) {
                $missing[] = $line;
            }
        }
        if ($missing === []) {
            return;
        }

        $content = rtrim($current);
        if ($content !== '') {
            $content .= "\n";
        }
        $content .= implode("\n", $missing) . "\n";
        $operations[] = new ScaffoldOperation(ScaffoldOperation::UPDATE, '.gitignore', $content, $current);
    }

    /**
     * @param list<ScaffoldOperation> $operations
     * @param array<string,string> $psr4
     * @param array<string,string|list<string>> $scripts
     * @param array<string,string> $scriptDescriptions
     */
    private function addComposerOperations(array &$operations, array $psr4, array $scripts, array $scriptDescriptions = []): void
    {
        $path = 'composer.json';
        $original = $this->composerContents();
        $data = $this->composerData($original);
        $changed = false;

        if ($psr4 !== []) {
            $autoload = $data->autoload ?? null;
            if ($autoload === null) {
                $autoload = new stdClass();
                $data->autoload = $autoload;
            }
            if (!$autoload instanceof stdClass) {
                throw new Ex("Cannot update '{$path}': autoload is not an object");
            }
            $autoloadPsr4 = $autoload->{'psr-4'} ?? null;
            if ($autoloadPsr4 === null) {
                $autoloadPsr4 = new stdClass();
                $autoload->{'psr-4'} = $autoloadPsr4;
            }
            if (!$autoloadPsr4 instanceof stdClass) {
                throw new Ex("Cannot update '{$path}': autoload.psr-4 is not an object");
            }
            foreach ($psr4 as $namespace => $directory) {
                if (property_exists($autoloadPsr4, $namespace)) {
                    if (!$this->composerPathMatches($autoloadPsr4->{$namespace}, $directory)) {
                        throw new Ex("Cannot update '{$path}': {$namespace} already maps to another directory");
                    }
                    continue;
                }
                $autoloadPsr4->{$namespace} = $directory;
                $changed = true;
            }
        }

        if ($scripts !== []) {
            $composerScripts = $data->scripts ?? null;
            if ($composerScripts === null) {
                $composerScripts = new stdClass();
                $data->scripts = $composerScripts;
            }
            if (!$composerScripts instanceof stdClass) {
                throw new Ex("Cannot update '{$path}': scripts is not an object");
            }
            foreach ($scripts as $name => $command) {
                $name = (string) $name;
                if (property_exists($composerScripts, $name)) {
                    if ($composerScripts->{$name} !== $command) {
                        throw new Ex("Cannot update '{$path}': script {$name} is already defined");
                    }
                    continue;
                }
                $composerScripts->{$name} = $command;
                $changed = true;
            }
        }

        if ($scriptDescriptions !== []) {
            $composerDescriptions = $data->{'scripts-descriptions'} ?? null;
            if ($composerDescriptions === null) {
                $composerDescriptions = new stdClass();
                $data->{'scripts-descriptions'} = $composerDescriptions;
            }
            if (!$composerDescriptions instanceof stdClass) {
                throw new Ex("Cannot update '{$path}': scripts-descriptions is not an object");
            }
            foreach ($scriptDescriptions as $name => $description) {
                $name = (string) $name;
                if (property_exists($composerDescriptions, $name)) {
                    if ($composerDescriptions->{$name} !== $description) {
                        throw new Ex("Cannot update '{$path}': description for script {$name} is already defined");
                    }
                    continue;
                }
                $composerDescriptions->{$name} = $description;
                $changed = true;
            }
        }

        if (!$changed) {
            return;
        }
        $operations[] = new ScaffoldOperation(ScaffoldOperation::UPDATE, $path, Json::pretty($data) . "\n", $original);
    }

    private function assertDefaultVendorDir(): void
    {
        $vendorDir = getenv('COMPOSER_VENDOR_DIR');
        if ($vendorDir === false) {
            $config = $this->composerData()->config ?? null;
            if ($config instanceof stdClass) {
                $vendorDir = $config->{'vendor-dir'} ?? null;
            } else {
                $vendorDir = null;
            }
        }
        if ($vendorDir !== null && !$this->isDefaultVendorDir($vendorDir)) {
            throw new Ex('Cannot scaffold with a custom Composer vendor-dir: use the default vendor directory');
        }
    }

    private function isDefaultVendorDir(mixed $vendorDir): bool
    {
        if (!is_string($vendorDir)) {
            return false;
        }
        if (DIRECTORY_SEPARATOR === '\\') {
            $vendorDir = str_replace('\\', '/', $vendorDir);
        }
        if (str_starts_with($vendorDir, '/') || preg_match('/^[A-Za-z]:/', $vendorDir) === 1) {
            $expected = Fs::join($this->baseDir, 'vendor');
            if (DIRECTORY_SEPARATOR === '\\') {
                $expected = str_replace('\\', '/', $expected);
            }
            $vendorDir = rtrim($vendorDir, '/');
            $expected = rtrim($expected, '/');
            if (DIRECTORY_SEPARATOR === '\\') {
                return strcasecmp($vendorDir, $expected) === 0;
            }
            return $vendorDir === $expected;
        }

        $segments = [];
        foreach (explode('/', $vendorDir) as $segment) {
            if ($segment !== '' && $segment !== '.') {
                $segments[] = $segment;
            }
        }
        return implode('/', $segments) === 'vendor';
    }

    private function composerContents(): string
    {
        $path = 'composer.json';
        $filename = $this->absolute($path);
        if (!is_file($filename)) {
            throw new Ex("Cannot scaffold without '{$path}'");
        }

        return Fs::getFile($filename);
    }

    private function composerData(?string $contents = null): stdClass
    {
        $path = 'composer.json';
        $contents ??= $this->composerContents();

        try {
            $data = json_decode($contents, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new Ex("Cannot parse '{$path}': {$e->getMessage()}", 0, $e);
        }
        if (!$data instanceof stdClass) {
            throw new Ex("Cannot parse '{$path}': the root value is not an object");
        }
        return $data;
    }

    private function composerPathMatches(mixed $current, string $directory): bool
    {
        if ($current === $directory) {
            return true;
        }
        return is_array($current) && in_array($directory, $current, true);
    }

    /**
     * @param array<string,string> $replacements
     */
    private function template(string $path, array $replacements = []): string
    {
        $filename = dirname(__DIR__, 2) . '/scaffold/' . $path;
        $template = Fs::getFile($filename);
        if ($template === '') {
            throw new Ex("Scaffold template '{$path}' is missing");
        }
        return strtr($template, $replacements);
    }

    private function absolute(string $path): string
    {
        return Fs::join($this->baseDir, $path);
    }

    private function dumpComposerAutoload(): string
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
        ];
        $pipes = [];
        $process = proc_open(self::COMPOSER_DUMP_AUTOLOAD . ' 2>&1', $descriptors, $pipes, $this->baseDir);
        if (!is_resource($process)) {
            throw new Ex('Composer autoload refresh failed: run ' . self::COMPOSER_DUMP_AUTOLOAD);
        }

        fclose($pipes[0]);
        $output = trim((string) stream_get_contents($pipes[1]));
        fclose($pipes[1]);
        $status = proc_close($process);

        if ($status !== 0) {
            $firstLine = explode("\n", $output)[0] ?? '';
            $detail = $firstLine !== '' ? ' (' . $firstLine . ')' : '';
            throw new Ex('Composer autoload refresh failed' . $detail . ': run ' . self::COMPOSER_DUMP_AUTOLOAD);
        }
        return 'Ran ' . self::COMPOSER_DUMP_AUTOLOAD;
    }
}
