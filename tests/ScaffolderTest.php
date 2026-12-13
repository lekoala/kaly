<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Ex;
use Kaly\Scaffold\Scaffolder;
use Kaly\Scaffold\ScaffoldOperation;
use Kaly\Tests\Support\TempDir;
use Kaly\Util\Fs;
use Kaly\Util\Json;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ScaffolderTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kaly-scaffold-' . uniqid();
        Fs::ensureDir($this->dir);
    }

    protected function tearDown(): void
    {
        TempDir::remove($this->dir);
    }

    public function testInitScaffoldsAnApplication(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        $scaffolder = new Scaffolder($this->dir, false);

        $plan = $scaffolder->planInit();
        $notes = $scaffolder->apply($plan);

        $this->assertSame([], $notes);
        $this->assertFileExists($this->dir . '/bootstrap.php');
        $this->assertFileExists($this->dir . '/public/index.php');
        $this->assertFileDoesNotExist($this->dir . '/public/router.php');
        $this->assertFileExists($this->dir . '/modules/App/config.php');
        $this->assertFileExists($this->dir . '/modules/App/src/Controller/IndexController.php');
        $this->assertSame("APP_DEBUG=false\nAPP_TIMEZONE=UTC\nAPP_SECRET=\n", Fs::getFile($this->dir . '/.env'));
        $this->assertSame("APP_DEBUG=true\n", Fs::getFile($this->dir . '/.env.local'));
        $this->assertSame("/vendor/\n/data/\n.env.local\n", Fs::getFile($this->dir . '/.gitignore'));

        $this->assertSame('modules/App/src/', $this->composerValue(['autoload', 'psr-4', 'App\\']));
        $composer = Json::decodeMap(Fs::getFile($this->dir . '/composer.json'));
        $this->assertArrayNotHasKey('scripts', $composer);
        $this->assertArrayNotHasKey('scripts-descriptions', $composer);
        $this->assertStringContainsString("\$module->mount('/')", Fs::getFile($this->dir . '/modules/App/config.php'));
        $this->assertStringContainsString(
            'Actions may declare route parameters and one trailing RequestInput parameter',
            Fs::getFile($this->dir . '/modules/App/src/Controller/IndexController.php'),
        );
        $this->assertStringContainsString(
            'docs/first-feature.md',
            Fs::getFile($this->dir . '/modules/App/src/Controller/IndexController.php'),
        );
        $this->assertSame(
            [
                'php -S 127.0.0.1:8000 -t public public/index.php',
                'Edit modules/App/src/Controller/IndexController.php to change the home page',
            ],
            $plan->nextSteps,
        );

        $this->assertSame([], $scaffolder->planInit()->operations);
    }

    public function testInitAcceptsThePreviouslyGeneratedFrontController(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        $scaffolder = new Scaffolder($this->dir, false);
        $scaffolder->apply($scaffolder->planInit());

        $index = Fs::getFile($this->dir . '/public/index.php');
        $legacyIndex = str_replace('/** @var \\Kaly\\Core\\App $app */' . "\n", '', $index);
        $this->assertNotSame($index, $legacyIndex);
        Fs::putFile($this->dir . '/public/index.php', $legacyIndex);

        $this->assertSame([], $scaffolder->planInit()->operations);
    }

    public function testInitPreservesExistingComposerScriptMetadata(): void
    {
        $scripts = [
            'serve' => '@php -S 127.0.0.1:8000 -t public public/index.php',
            'db:seed' => '@php bin/db-seed.php',
        ];
        $descriptions = [
            'serve' => 'Start the PHP development server',
            'db:seed' => 'Populate the database with demo content',
        ];
        $aliases = [
            'db:seed' => ['seed'],
        ];
        $this->writeComposer([
            'name' => 'test/app',
            'scripts' => $scripts,
            'scripts-descriptions' => $descriptions,
            'scripts-aliases' => $aliases,
        ]);

        $scaffolder = new Scaffolder($this->dir, false);
        $scaffolder->apply($scaffolder->planInit());

        $composer = Json::decodeMap(Fs::getFile($this->dir . '/composer.json'));
        $this->assertSame('modules/App/src/', $this->composerValue(['autoload', 'psr-4', 'App\\']));
        $this->assertSame($scripts, $composer['scripts'] ?? null);
        $this->assertSame($descriptions, $composer['scripts-descriptions'] ?? null);
        $this->assertSame($aliases, $composer['scripts-aliases'] ?? null);
    }

    public function testInitDryRunDoesNotWrite(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        $scaffolder = new Scaffolder($this->dir, false);

        $scaffolder->apply($scaffolder->planInit(), true);

        $this->assertFileDoesNotExist($this->dir . '/bootstrap.php');
        $this->assertFileDoesNotExist($this->dir . '/modules/App/config.php');
        $this->assertSame(['name' => 'test/app'], Json::decodeMap(Fs::getFile($this->dir . '/composer.json')));
    }

    public function testScaffolderCliInitHelpDoesNotWriteFiles(): void
    {
        [$exit, $stdout, $stderr] = $this->php([dirname(__DIR__) . '/bin/kaly', 'init', '--help'], $this->dir);

        $this->assertSame(0, $exit, $stderr);
        $this->assertSame('', $stderr);
        $this->assertStringContainsString('bin/kaly init', $stdout);
        $this->assertStringContainsString('--dry-run', $stdout);
        $entries = array_diff(scandir($this->dir) ?: [], ['.', '..']);
        $this->assertSame([], array_values($entries));
    }

    public function testScaffolderCliModuleHelpDoesNotWriteFiles(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        $composer = Fs::getFile($this->dir . '/composer.json');

        [$exit, $stdout, $stderr] = $this->php([dirname(__DIR__) . '/bin/kaly', 'make:module', 'Blog', '--help'], $this->dir);

        $this->assertSame(0, $exit, $stderr);
        $this->assertSame('', $stderr);
        $this->assertStringContainsString('bin/kaly make:module', $stdout);
        $this->assertStringContainsString('<Name>', $stdout);
        $this->assertStringContainsString('--dry-run', $stdout);
        $this->assertSame($composer, Fs::getFile($this->dir . '/composer.json'));
        $this->assertFileDoesNotExist($this->dir . '/modules/Blog/config.php');
    }

    public function testScaffolderCliScriptHelpDoesNotWriteFiles(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        Fs::putFile($this->dir . '/bootstrap.php', "<?php\n");
        $composer = Fs::getFile($this->dir . '/composer.json');
        $bootstrap = Fs::getFile($this->dir . '/bootstrap.php');

        [$exit, $stdout, $stderr] = $this->php([dirname(__DIR__) . '/bin/kaly', 'make:script', 'db:seed', '--help'], $this->dir);

        $this->assertSame(0, $exit, $stderr);
        $this->assertSame('', $stderr);
        $this->assertStringContainsString('bin/kaly make:script', $stdout);
        $this->assertStringContainsString('--description <description>', $stdout);
        $this->assertStringContainsString('<name>', $stdout);
        $this->assertSame($composer, Fs::getFile($this->dir . '/composer.json'));
        $this->assertSame($bootstrap, Fs::getFile($this->dir . '/bootstrap.php'));
        $this->assertFileDoesNotExist($this->dir . '/bin/db-seed.php');
    }

    public function testScaffolderCliPrintsNextStepsAfterSuccessfulGeneration(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        $kaly = dirname(__DIR__) . '/bin/kaly';

        [$exit, $stdout, $stderr] = $this->php([$kaly, 'init'], $this->dir);
        $this->assertSame(0, $exit, $stderr);
        $this->assertStringContainsString("Next steps:\n", $stdout);
        $this->assertStringContainsString('php -S 127.0.0.1:8000 -t public public/index.php', $stdout);
        $this->assertStringContainsString('Edit modules/App/src/Controller/IndexController.php to change the home page', $stdout);

        [$exit, $stdout, $stderr] = $this->php([$kaly, 'make:module', 'content-hub'], $this->dir);
        $this->assertSame(0, $exit, $stderr);
        $this->assertStringContainsString('Edit modules/content-hub/src/Controller/IndexController.php', $stdout);
        $this->assertStringContainsString('It answers GET /content-hub by convention', $stdout);

        [$exit, $stdout, $stderr] = $this->php([$kaly, 'make:script', 'db:seed'], $this->dir);
        $this->assertSame(0, $exit, $stderr);
        $this->assertStringContainsString('Edit bin/db-seed.php', $stdout);
        $this->assertStringContainsString('php bin/db-seed.php --help', $stdout);
        $this->assertStringContainsString("php bin/db-seed.php\n", $stdout);
    }

    public function testScaffolderCliDryRunDoesNotPrintNextSteps(): void
    {
        $this->writeComposer(['name' => 'test/app']);

        [$exit, $stdout, $stderr] = $this->php([dirname(__DIR__) . '/bin/kaly', 'init', '--dry-run'], $this->dir);

        $this->assertSame(0, $exit, $stderr);
        $this->assertStringContainsString('Would create bootstrap.php', $stdout);
        $this->assertStringNotContainsString('Next steps:', $stdout);
    }

    public function testScaffolderCliRejectsOptionsOtherCommandsDoNotAccept(): void
    {
        [$exit, $stdout, $stderr] = $this->php([dirname(__DIR__) . '/bin/kaly', 'init', '--description', 'Custom'], $this->dir);

        $this->assertSame(2, $exit);
        $this->assertSame('', $stdout);
        $this->assertStringContainsString('Unknown option --description', $stderr);
        $entries = array_diff(scandir($this->dir) ?: [], ['.', '..']);
        $this->assertSame([], array_values($entries));
    }

    public function testMakeModuleScaffoldsAConventionalModule(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        $scaffolder = new Scaffolder($this->dir, false);

        $scaffolder->apply($scaffolder->planModule('Blog'));

        $config = Fs::getFile($this->dir . '/modules/Blog/config.php');
        $controller = Fs::getFile($this->dir . '/modules/Blog/src/Controller/IndexController.php');
        $this->assertStringContainsString('return static function (): void', $config);
        $this->assertStringContainsString('may receive ModuleConfig $module', $config);
        $this->assertStringContainsString('and Definitions $di', $config);
        $this->assertStringNotContainsString('use Kaly\Di\Definitions;', $config);
        $this->assertStringContainsString('namespace Blog\Controller;', $controller);
        $this->assertStringContainsString('GET /blog reaches this method by convention', $controller);
        $this->assertStringContainsString('Actions may declare route parameters and one trailing RequestInput parameter', $controller);
        $this->assertStringContainsString('docs/first-feature.md', $controller);
        $this->assertStringContainsString("return 'Blog';", $controller);
        $this->assertSame('modules/Blog/src/', $this->composerValue(['autoload', 'psr-4', 'Blog\\']));
        $this->assertSame(
            [
                'Edit modules/Blog/src/Controller/IndexController.php',
                'It answers GET /blog by convention',
            ],
            $scaffolder->planModule('Blog')->nextSteps,
        );
        $this->assertSame([], $scaffolder->planModule('Blog')->operations);
    }

    public function testMakeModuleAcceptsDashSeparatedNames(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        $scaffolder = new Scaffolder($this->dir, false);

        $scaffolder->apply($scaffolder->planModule('content-hub'));

        $controller = Fs::getFile($this->dir . '/modules/content-hub/src/Controller/IndexController.php');
        $this->assertStringContainsString('namespace ContentHub\Controller;', $controller);
        $this->assertStringContainsString('GET /content-hub reaches this method by convention', $controller);
        $this->assertSame('modules/content-hub/src/', $this->composerValue(['autoload', 'psr-4', 'ContentHub\\']));
    }

    public function testMakeScriptScaffoldsADirectlyExecutableScript(): void
    {
        $this->writeComposer([
            'name' => 'test/app',
            'scripts' => [
                'existing' => '@php bin/existing.php',
            ],
            'scripts-descriptions' => [
                'existing' => 'Existing description',
            ],
        ]);
        $composer = Fs::getFile($this->dir . '/composer.json');
        Fs::putFile($this->dir . '/bootstrap.php', "<?php\n");
        $scaffolder = new Scaffolder($this->dir);

        $notes = $scaffolder->apply($scaffolder->planScript('db:seed', 'Populate the database with demo content'));

        $this->assertSame([], $notes);
        $scriptFile = $this->dir . '/bin/db-seed.php';
        $script = Fs::getFile($scriptFile);
        $this->assertStringContainsString('Populate the database with demo content', $script);
        $this->assertStringContainsString('/** @var \\Kaly\\Core\\App $app */', $script);
        $this->assertStringContainsString('Args::cli($argv, description:', $script);
        $this->assertStringNotContainsString('$args = Args::cli', $script);
        $this->assertStringNotContainsString('Your script goes here', $script);
        $this->assertStringNotContainsString('Args::parse(', $script);
        $this->assertStringNotContainsString('use Kaly\\Ex;', $script);
        $this->assertSame(
            [
                'Edit bin/db-seed.php',
                'php bin/db-seed.php --help',
                'php bin/db-seed.php',
            ],
            $scaffolder->planScript('db:seed', 'Populate the database with demo content')->nextSteps,
        );
        [$lintExit, $lintOutput, $lintError] = $this->php(['-l', $scriptFile]);
        $this->assertSame(0, $lintExit, $lintOutput . $lintError);
        $this->assertSame($composer, Fs::getFile($this->dir . '/composer.json'));
        $this->assertSame([], $scaffolder->planScript('db:seed', 'Populate the database with demo content')->operations);
    }

    public function testMakeScriptUsesADefaultDescriptionAndSimpleFilename(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        $composer = Fs::getFile($this->dir . '/composer.json');
        Fs::putFile($this->dir . '/bootstrap.php', "<?php\n");

        $scaffolder = new Scaffolder($this->dir, false);
        $scaffolder->apply($scaffolder->planScript('seed'));

        $this->assertFileExists($this->dir . '/bin/seed.php');
        $this->assertStringContainsString('Run the seed script', Fs::getFile($this->dir . '/bin/seed.php'));
        $this->assertSame($composer, Fs::getFile($this->dir . '/composer.json'));
    }

    public function testComposerCommandNamesDoNotConstrainScriptNames(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        Fs::putFile($this->dir . '/bootstrap.php', "<?php\n");

        $plan = (new Scaffolder($this->dir, false))->planScript('install');

        $this->assertNotSame([], $plan->operations);
    }

    public function testEquivalentScriptNamesUseOrdinaryFileIdempotence(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        Fs::putFile($this->dir . '/bootstrap.php', "<?php\n");
        $scaffolder = new Scaffolder($this->dir, false);
        $scaffolder->apply($scaffolder->planScript('db-seed', 'Same description'));

        $this->assertSame([], $scaffolder->planScript('db:seed', 'Same description')->operations);

        try {
            $scaffolder->planScript('db:seed', 'Different description');
            $this->fail('Different content targeting the same file should have been rejected');
        } catch (Ex $e) {
            $this->assertStringContainsString('already exists with different content', $e->getMessage());
        }
    }

    /** @return array<string, array{string}> */
    public static function invalidScriptNames(): array
    {
        return [
            'empty' => [''],
            'uppercase' => ['Db:seed'],
            'empty segment' => ['db::seed'],
            'trailing colon' => ['db:'],
            'slash' => ['db/seed'],
            'path traversal' => ['../seed'],
            'leading dash' => ['-seed'],
            'digit-only' => ['123'],
            'digit-starting segment' => ['db:2seed'],
            'windows device name' => ['con'],
            'windows device collision' => ['com1'],
        ];
    }

    #[DataProvider('invalidScriptNames')]
    public function testInvalidScriptNamesAreRejected(string $name): void
    {
        $this->writeComposer(['name' => 'test/app']);
        Fs::putFile($this->dir . '/bootstrap.php', "<?php\n");

        $this->expectException(Ex::class);
        (new Scaffolder($this->dir, false))->planScript($name);
    }

    public function testMakeScriptRequiresTheApplicationBootstrap(): void
    {
        $this->writeComposer(['name' => 'test/app']);

        $this->expectException(Ex::class);
        $this->expectExceptionMessage('bootstrap.php is missing');
        (new Scaffolder($this->dir, false))->planScript('db:seed');
    }

    public function testMakeScriptDryRunDoesNotWrite(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        Fs::putFile($this->dir . '/bootstrap.php', "<?php\n");
        $scaffolder = new Scaffolder($this->dir);

        $notes = $scaffolder->apply($scaffolder->planScript('db:seed'), true);

        $this->assertSame([], $notes);
        $this->assertFileDoesNotExist($this->dir . '/bin/db-seed.php');
        $this->assertSame(['name' => 'test/app'], Json::decodeMap(Fs::getFile($this->dir . '/composer.json')));
    }

    #[DataProvider('invalidModuleNames')]
    public function testInvalidModuleNamesAreRejected(string $name): void
    {
        $this->writeComposer(['name' => 'test/app']);
        $this->expectException(Ex::class);

        (new Scaffolder($this->dir, false))->planModule($name);
    }

    /** @return array<string, array{string}> */
    public static function invalidModuleNames(): array
    {
        return [
            'empty' => [''],
            'leading digit' => ['1Blog'],
            'space' => ['My Module'],
            'path traversal' => ['../Blog'],
            'underscore' => ['My_Module'],
            'capitalized dash' => ['Content-Hub'],
        ];
    }

    public function testModuleIdsMustBeUnique(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        $scaffolder = new Scaffolder($this->dir, false);
        $scaffolder->apply($scaffolder->planInit());

        $this->expectException(Ex::class);
        $scaffolder->planModule('APP');
    }

    public function testModuleNamespacesMustBeUniqueCaseInsensitively(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        Fs::ensureDir($this->dir . '/modules/MyModule');

        $this->expectException(Ex::class);
        (new Scaffolder($this->dir, false))->planModule('Mymodule');
    }

    public function testExistingDifferentFileIsNeverOverwritten(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        Fs::putFile($this->dir . '/modules/Blog/config.php', "<?php\n// custom\n");

        $this->expectException(Ex::class);
        (new Scaffolder($this->dir, false))->planModule('Blog');
    }

    public function testEarlierGeneratedFilesAreConflictsRatherThanMigrated(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        Fs::putFile($this->dir . '/modules/Blog/config.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            use Kaly\Core\ModuleConfig;
            use Kaly\Di\Definitions;

            return static function (ModuleConfig $module, Definitions $di): void {
            };
            PHP);

        try {
            (new Scaffolder($this->dir, false))->planModule('Blog');
            $this->fail('An intact file generated by an earlier scaffolder version should not be migrated implicitly');
        } catch (Ex $e) {
            $this->assertStringContainsString('already exists with different content', $e->getMessage());
        }
    }

    public function testChangedComposerUpdateIsRejectedBeforeAnyWrite(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        $scaffolder = new Scaffolder($this->dir, false);
        $plan = $scaffolder->planInit();
        $this->writeComposer(['name' => 'test/app', 'extra' => ['changed' => true]]);

        try {
            $scaffolder->apply($plan);
            $this->fail('The stale composer update should have been rejected');
        } catch (Ex $e) {
            $this->assertStringContainsString('changed since scaffolding was planned', $e->getMessage());
        }
        $this->assertFileDoesNotExist($this->dir . '/bootstrap.php');
    }

    public function testFileBlockingParentDirectoryIsDetectedBeforeAnyWrite(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        Fs::putFile($this->dir . '/modules', "not a directory\n");
        $scaffolder = new Scaffolder($this->dir, false);

        try {
            $scaffolder->apply($scaffolder->planModule('Blog'));
            $this->fail('The blocking file should have been rejected');
        } catch (Ex $e) {
            $this->assertStringContainsString('blocks a parent directory', $e->getMessage());
        }
        $this->assertSame(['name' => 'test/app'], Json::decodeMap(Fs::getFile($this->dir . '/composer.json')));
    }

    public function testDanglingSymlinkIsNeverFollowed(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        $scaffolder = new Scaffolder($this->dir, false);
        $plan = $scaffolder->planInit();
        $outside = sys_get_temp_dir() . '/kaly-scaffold-outside-' . uniqid();
        if (!@symlink($outside, $this->dir . '/.env')) {
            $this->markTestSkipped('Symbolic links are not available');
        }

        try {
            $scaffolder->apply($plan);
            $this->fail('The symbolic link should have been rejected');
        } catch (Ex $e) {
            $this->assertStringContainsString('symbolic link', $e->getMessage());
        }
        $this->assertFileDoesNotExist($outside);
        $this->assertFileDoesNotExist($this->dir . '/bootstrap.php');
    }

    public function testSuccessfulWritesAreReportedAsTheyHappen(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        $scaffolder = new Scaffolder($this->dir, false);
        $plan = $scaffolder->planInit();
        $reported = [];

        $scaffolder->apply($plan, false, static function (ScaffoldOperation $operation) use (&$reported): void {
            $reported[] = $operation->path;
        });

        $this->assertSame(array_map(static fn(ScaffoldOperation $operation) => $operation->path, $plan->operations), $reported);
    }

    public function testComposerEmptyObjectsStayObjects(): void
    {
        Fs::putFile($this->dir . '/composer.json', '{"name":"test/app","config":{},"extra":{}}' . "\n");

        $scaffolder = new Scaffolder($this->dir, false);
        $scaffolder->apply($scaffolder->planModule('Blog'));

        $decoded = json_decode(Fs::getFile($this->dir . '/composer.json'), false, 512, JSON_THROW_ON_ERROR);
        if (!$decoded instanceof \stdClass) {
            $this->fail('Composer root is not an object');
        }
        $this->assertInstanceOf(\stdClass::class, $decoded->config);
        $this->assertInstanceOf(\stdClass::class, $decoded->extra);
    }

    #[DataProvider('customVendorDirs')]
    public function testInitRejectsACustomComposerVendorDir(string $vendorDir): void
    {
        $this->writeComposer([
            'name' => 'test/app',
            'config' => [
                'vendor-dir' => $vendorDir,
            ],
        ]);

        $this->expectException(Ex::class);
        (new Scaffolder($this->dir, false))->planInit();
    }

    #[DataProvider('customVendorDirs')]
    public function testMakeScriptRejectsACustomComposerVendorDir(string $vendorDir): void
    {
        $this->writeComposer([
            'name' => 'test/app',
            'config' => [
                'vendor-dir' => $vendorDir,
            ],
        ]);
        Fs::putFile($this->dir . '/bootstrap.php', "<?php\n");

        $this->expectException(Ex::class);
        (new Scaffolder($this->dir, false))->planScript('db:seed');
    }

    /** @return array<string, array{string}> */
    public static function customVendorDirs(): array
    {
        $cases = [
            'custom directory' => ['custom-vendor'],
        ];
        if (DIRECTORY_SEPARATOR !== '\\') {
            $cases['backslash is not a separator on this platform'] = ['.\\vendor'];
        }
        return $cases;
    }

    #[DataProvider('equivalentVendorDirs')]
    public function testEquivalentDefaultVendorDirsAreAccepted(string $vendorDir): void
    {
        $this->writeComposer([
            'name' => 'test/app',
            'config' => [
                'vendor-dir' => $vendorDir,
            ],
        ]);

        $operations = (new Scaffolder($this->dir, false))->planInit()->operations;
        $this->assertNotEmpty($operations);
    }

    /** @return array<string, array{string}> */
    public static function equivalentVendorDirs(): array
    {
        return [
            'current directory prefix' => ['./vendor'],
            'trailing slash' => ['vendor/'],
            'redundant separators' => ['./vendor//'],
        ];
    }

    public function testComposerConflictsAreRejected(): void
    {
        $this->writeComposer([
            'name' => 'test/app',
            'autoload' => [
                'psr-4' => [
                    'Blog\\' => 'src/Blog/',
                ],
            ],
        ]);

        $this->expectException(Ex::class);
        (new Scaffolder($this->dir, false))->planModule('Blog');
    }

    public function testGeneratedApplicationUsesOneFrontControllerOnPhpServer(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        $scaffolder = new Scaffolder($this->dir);
        try {
            $scaffolder->apply($scaffolder->planInit());
        } catch (Ex $e) {
            if (str_starts_with($e->getMessage(), 'Composer autoload refresh failed')) {
                $this->markTestSkipped('The composer executable is not available');
            }
            throw $e;
        }

        // The generated application normally gets Kaly from its own Composer
        // installation. This fixture only runs dump-autoload, so preload the
        // repository autoloader before the generated one.
        $autoload = var_export(dirname(__DIR__) . '/vendor/autoload.php', true);
        $bootstrap = Fs::getFile($this->dir . '/bootstrap.php');
        $bootstrap = str_replace(
            "require __DIR__ . '/vendor/autoload.php';",
            'require ' . $autoload . ";\nrequire __DIR__ . '/vendor/autoload.php';",
            $bootstrap,
        );
        Fs::putFile($this->dir . '/bootstrap.php', $bootstrap);

        Fs::putFile($this->dir . '/public/hello world.txt', "static text\n");
        Fs::putFile($this->dir . '/public/feed.xml', "<xml>feed</xml>\n");
        Fs::putFile($this->dir . '/public/.env', 'DOTFILE-SENTINEL');
        Fs::putFile($this->dir . '/private.txt', 'PRIVATE-SENTINEL');

        $controller = Fs::getFile($this->dir . '/modules/App/src/Controller/IndexController.php');
        $controller = preg_replace(
            '/\n}\s*$/',
            "\n\n    public function sitemap(): string\n    {\n        return 'dynamic sitemap';\n    }\n}\n",
            $controller,
        );
        $this->assertIsString($controller);
        Fs::putFile($this->dir . '/modules/App/src/Controller/IndexController.php', $controller);
        Fs::putFile($this->dir . '/modules/App/config.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            use App\Controller\IndexController;
            use Kaly\Core\ModuleConfig;
            use Kaly\Di\Definitions;
            use Kaly\Router\Routes;

            return static function (ModuleConfig $module, Definitions $di): void {
                $module->mount('/');
                $module->routes(static function (Routes $routes): void {
                    $routes->get('/sitemap.xml', [IndexController::class, 'sitemap']);
                });
            };
            PHP);

        [$process, $port] = $this->startPhpServer();
        try {
            [$status, $body] = $this->httpGet($port, '/');
            $this->assertSame(200, $status);
            $this->assertSame('Hello, Kaly!', $body);

            [$status, $body] = $this->httpGet($port, '/hello%20world.txt');
            $this->assertSame(200, $status);
            $this->assertSame("static text\n", $body);

            [$status, $body] = $this->httpGet($port, '/feed.xml');
            $this->assertSame(200, $status);
            $this->assertSame("<xml>feed</xml>\n", $body);

            [$status, $body] = $this->httpGet($port, '/sitemap.xml');
            $this->assertSame(200, $status);
            $this->assertSame('dynamic sitemap', $body);

            [$status, $body] = $this->httpGet($port, '/index.php');
            $this->assertSame(404, $status);
            $this->assertNotSame('', $body);
            $this->assertStringNotContainsString('Hello, Kaly!', $body);

            foreach (['/.env', '/../private.txt', '/%2e%2e/private.txt'] as $path) {
                [$status, $body] = $this->httpGet($port, $path);
                $this->assertSame(404, $status, $path);
                $this->assertStringNotContainsString('SENTINEL', $body, $path);
            }
        } finally {
            proc_terminate($process);
            proc_close($process);
        }
    }

    public function testGeneratedApplicationAnswersByConvention(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        $scaffolder = new Scaffolder($this->dir);
        try {
            $scaffolder->apply($scaffolder->planInit());
            $scaffolder->apply($scaffolder->planModule('SmokeBlog'));
        } catch (Ex $e) {
            if (str_starts_with($e->getMessage(), 'Composer autoload refresh failed')) {
                $this->markTestSkipped('The composer executable is not available');
            }
            throw $e;
        }

        $root = dirname(__DIR__);

        $script = <<<'PHP'
            <?php

            declare(strict_types=1);

            use Kaly\Core\App;
            use Nyholm\Psr7\ServerRequest;

            require __KALY_AUTOLOAD__;
            $app = require __BOOTSTRAP__;

            if (!$app instanceof App) {
                fwrite(STDERR, "bootstrap did not return an app\n");
                exit(1);
            }

            $home = $app->handle(new ServerRequest('GET', '/'));
            if ($home->getStatusCode() !== 200 || !str_contains((string) $home->getBody(), 'Hello, Kaly!')) {
                fwrite(STDERR, 'home failed: ' . $home->getStatusCode() . "\n");
                exit(1);
            }

            $blog = $app->handle(new ServerRequest('GET', '/smoke-blog'));
            if ($blog->getStatusCode() !== 200 || trim((string) $blog->getBody()) !== 'SmokeBlog') {
                fwrite(STDERR, 'module failed: ' . $blog->getStatusCode() . ' ' . (string) $blog->getBody() . "\n");
                exit(1);
            }

            echo 'ok';
            PHP;
        $script = strtr($script, [
            '__KALY_AUTOLOAD__' => var_export($root . '/vendor/autoload.php', true),
            '__BOOTSTRAP__' => var_export($this->dir . '/bootstrap.php', true),
        ]);
        $scriptFile = $this->dir . '/smoke.php';
        Fs::putFile($scriptFile, $script);

        [$exit, $stdout, $stderr] = $this->php([$scriptFile]);

        $this->assertSame(0, $exit, $stderr);
        $this->assertSame('ok', $stdout, $stderr);
    }

    /**
     * @param list<string> $path
     */
    private function composerValue(array $path): mixed
    {
        $value = Json::decodeMap(Fs::getFile($this->dir . '/composer.json'));
        foreach ($path as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                $this->fail('Composer key missing: ' . implode('.', $path));
            }
            $value = $value[$key];
        }
        return $value;
    }

    /** @param array<string,mixed> $data */
    private function writeComposer(array $data): void
    {
        Fs::putFile($this->dir . '/composer.json', Json::pretty($data) . "\n");
    }

    /**
     * @return array{resource, int}
     */
    private function startPhpServer(): array
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($socket === false) {
            $this->markTestSkipped('Cannot allocate a local TCP port: ' . $error);
        }
        $name = stream_socket_get_name($socket, false);
        fclose($socket);
        $this->assertIsString($name);
        $port = (int) substr($name, strrpos($name, ':') + 1);
        $this->assertGreaterThan(0, $port);

        $log = $this->dir . '/php-server.log';
        $process = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', 'public', 'public/index.php'],
            [
                1 => ['file', $log, 'a'],
                2 => ['file', $log, 'a'],
            ],
            $pipes,
            $this->dir,
        );
        $this->assertIsResource($process);

        for ($attempt = 0; $attempt < 100; $attempt++) {
            $connection = @fsockopen('127.0.0.1', $port);
            if (is_resource($connection)) {
                fclose($connection);
                return [$process, $port];
            }
            if (!proc_get_status($process)['running']) {
                proc_close($process);
                $this->fail('The PHP development server did not start: ' . Fs::getFile($log));
            }
            usleep(50_000);
        }

        proc_terminate($process);
        proc_close($process);
        $this->fail('The PHP development server did not accept connections: ' . Fs::getFile($log));
    }

    /**
     * @return array{int, string}
     */
    private function httpGet(int $port, string $path): array
    {
        $socket = fsockopen('127.0.0.1', $port);
        $this->assertIsResource($socket);
        fwrite($socket, "GET {$path} HTTP/1.1\r\nHost: 127.0.0.1:{$port}\r\nConnection: close\r\n\r\n");
        $response = (string) stream_get_contents($socket);
        fclose($socket);

        $head = explode("\r\n\r\n", $response, 2);
        $this->assertCount(2, $head, 'Malformed HTTP response');
        if (preg_match('#^HTTP/\S+ (\d{3}) #', $head[0], $matches) !== 1) {
            $this->fail('Malformed HTTP status line');
        }
        return [(int) $matches[1], $head[1]];
    }

    /**
     * @param list<string> $args
     * @return array{int, string, string}
     */
    private function php(array $args, ?string $cwd = null): array
    {
        $process = proc_open([PHP_BINARY, ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
        $this->assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($process), $stdout, $stderr];
    }
}
