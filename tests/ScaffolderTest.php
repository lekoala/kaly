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
        $this->assertFileExists($this->dir . '/public/router.php');
        $this->assertFileExists($this->dir . '/modules/App/config.php');
        $this->assertFileExists($this->dir . '/modules/App/src/Controller/IndexController.php');
        $this->assertSame("APP_DEBUG=false\nAPP_TIMEZONE=UTC\nAPP_SECRET=\n", Fs::getFile($this->dir . '/.env'));
        $this->assertSame("APP_DEBUG=true\n", Fs::getFile($this->dir . '/.env.local'));
        $this->assertSame("/vendor/\n.env.local\n", Fs::getFile($this->dir . '/.gitignore'));

        $this->assertSame('modules/App/src/', $this->composerValue(['autoload', 'psr-4', 'App\\']));
        $this->assertSame(
            ['Composer\\Config::disableProcessTimeout', 'php -S 127.0.0.1:8000 -t public public/router.php'],
            $this->composerValue(['scripts', 'serve']),
        );
        $this->assertStringContainsString("\$module->mount('/')", Fs::getFile($this->dir . '/modules/App/config.php'));

        $this->assertSame([], $scaffolder->planInit()->operations);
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

    public function testMakeModuleScaffoldsAConventionalModule(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        $scaffolder = new Scaffolder($this->dir, false);

        $scaffolder->apply($scaffolder->planModule('Blog'));

        $config = Fs::getFile($this->dir . '/modules/Blog/config.php');
        $controller = Fs::getFile($this->dir . '/modules/Blog/src/Controller/IndexController.php');
        $this->assertStringContainsString('return static function (Module $module, Definitions $di): void', $config);
        $this->assertStringContainsString('namespace Blog\Controller;', $controller);
        $this->assertStringContainsString("return 'Blog';", $controller);
        $this->assertSame('modules/Blog/src/', $this->composerValue(['autoload', 'psr-4', 'Blog\\']));
        $this->assertSame([], $scaffolder->planModule('Blog')->operations);
    }

    public function testMakeModuleAcceptsDashSeparatedNames(): void
    {
        $this->writeComposer(['name' => 'test/app']);
        $scaffolder = new Scaffolder($this->dir, false);

        $scaffolder->apply($scaffolder->planModule('content-hub'));

        $controller = Fs::getFile($this->dir . '/modules/content-hub/src/Controller/IndexController.php');
        $this->assertStringContainsString('namespace ContentHub\Controller;', $controller);
        $this->assertSame('modules/content-hub/src/', $this->composerValue(['autoload', 'psr-4', 'ContentHub\\']));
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
    public function testCustomComposerVendorDirIsRejected(string $vendorDir): void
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
     * @param list<string> $args
     * @return array{int, string, string}
     */
    private function php(array $args): array
    {
        $process = proc_open([PHP_BINARY, ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($process), $stdout, $stderr];
    }
}
