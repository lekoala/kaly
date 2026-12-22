<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Asset\AssetPublisher;
use Kaly\Asset\AssetsInterface;
use Kaly\Asset\AssetSources;
use Kaly\Asset\Middleware\AssetServer;
use Kaly\Core\App;
use Kaly\Core\ErrorHandler;
use Kaly\Di\Definitions;
use Kaly\Ex;
use Kaly\Test\PredefinedResponseHandler;
use Kaly\Tests\Support\TempDir;
use Kaly\Util\Fs;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;

class AppAssetSourcesTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kaly-app-assets-' . uniqid();
    }

    protected function tearDown(): void
    {
        ErrorHandler::restoreDefaults();
        TempDir::remove($this->base);
    }

    private function seedApp(string $base): void
    {
        Fs::putFile($base . '/assets/app.js', 'app');
        Fs::putFile($base . '/modules/Admin/config.php', "<?php\n\ndeclare(strict_types=1);\n");
        Fs::putFile($base . '/modules/Admin/assets/admin.js', 'admin');
        Fs::putFile($base . '/vendor/editor/assets/editor.js', 'editor');
        Fs::putFile($base . '/vendor/audit/assets/audit.js', 'audit');
    }

    private function editorAssets(string $base): string
    {
        return $base . '/vendor/editor/assets';
    }

    private function auditAssets(string $base): string
    {
        return $base . '/vendor/audit/assets';
    }

    /**
     * Discovered directories mix both separators on Windows.
     *
     * @param array<string,string> $expected
     * @param array<string,string> $actual
     */
    private function assertSameDirectories(array $expected, array $actual): void
    {
        $normalize = static fn(string $dir): string => str_replace(DIRECTORY_SEPARATOR, '/', $dir);
        $this->assertSame(array_map($normalize, $expected), array_map($normalize, $actual));
    }

    private function seedModuleWithCustomAssetSources(string $base): void
    {
        Fs::putFile($base . '/modules/Admin/config.php', <<<'PHP'
            <?php

            declare(strict_types=1);

            use Kaly\Asset\AssetSources;
            use Kaly\Core\ModuleConfig;
            use Kaly\Di\Definitions;

            return static function (ModuleConfig $module, Definitions $di): void {
                $di->instance(AssetSources::class, new AssetSources(['custom' => dirname(__DIR__, 2) . '/custom-assets']));
            };
            PHP);
    }

    public function testApplicationWithoutContributionKeepsConventionalSources(): void
    {
        $this->seedApp($this->base);
        $app = App::create($this->base, false)->boot();
        try {
            $this->assertSameDirectories(
                [
                    'app' => $this->base . '/assets',
                    'admin' => $this->base . '/modules/Admin/assets',
                ],
                $app->container()->get(AssetSources::class)->all(),
            );
        } finally {
            $app->shutdown();
        }
    }

    public function testPackageContributionPreservesApplicationAndModuleSources(): void
    {
        $this->seedApp($this->base);
        $app = App::create($this->base, false)->debug()->addAssetSource('editor', $this->editorAssets($this->base))->boot();

        try {
            $sources = $app->container()->get(AssetSources::class);
            $this->assertSameDirectories(
                [
                    'app' => $this->base . '/assets',
                    'admin' => $this->base . '/modules/Admin/assets',
                    'editor' => $this->editorAssets($this->base),
                ],
                $sources->all(),
            );

            // URL generation, development serving and publishing all read the same registry
            $assets = $app->container()->get(AssetsInterface::class);
            $this->assertSame('/_assets/editor/editor.js', $assets->url('@editor/editor.js'));

            $server = $app->container()->get(AssetServer::class);
            $response = $server->process(
                new ServerRequest('GET', '/_assets/editor/editor.js'),
                new PredefinedResponseHandler(new Response(404)),
            );
            try {
                $this->assertSame(200, $response->getStatusCode());
                $this->assertSame('editor', (string) $response->getBody());
            } finally {
                $response->getBody()->close();
            }

            $publisher = $app->container()->get(AssetPublisher::class);
            $this->assertSame('v1', $publisher->publish('v1'));
            $this->assertSame('app', Fs::getFile($this->base . '/public/assets/v1/app/app.js'));
            $this->assertSame('admin', Fs::getFile($this->base . '/public/assets/v1/admin/admin.js'));
            $this->assertSame('editor', Fs::getFile($this->base . '/public/assets/v1/editor/editor.js'));
        } finally {
            $app->shutdown();
        }
    }

    public function testIndependentPackageContributionsAreCumulative(): void
    {
        $this->seedApp($this->base);
        $app = App::create($this->base, false)
            ->addAssetSource('editor', $this->editorAssets($this->base))
            ->addAssetSource('audit', $this->auditAssets($this->base))
            ->boot();

        try {
            $sources = $app->container()->get(AssetSources::class);
            $this->assertSame($this->editorAssets($this->base), $sources->get('editor'));
            $this->assertSame($this->auditAssets($this->base), $sources->get('audit'));
        } finally {
            $app->shutdown();
        }
    }

    public function testNumericPackageNamespaceIsPreserved(): void
    {
        $this->seedApp($this->base);
        $app = App::create($this->base, false)->debug()->addAssetSource('123', $this->editorAssets($this->base))->boot();

        try {
            $sources = $app->container()->get(AssetSources::class);
            $this->assertSame($this->editorAssets($this->base), $sources->get('123'));

            $assets = $app->container()->get(AssetsInterface::class);
            $this->assertSame('/_assets/123/editor.js', $assets->url('@123/editor.js'));

            $server = $app->container()->get(AssetServer::class);
            $response = $server->process(
                new ServerRequest('GET', '/_assets/123/editor.js'),
                new PredefinedResponseHandler(new Response(404)),
            );
            try {
                $this->assertSame(200, $response->getStatusCode());
                $this->assertSame('editor', (string) $response->getBody());
            } finally {
                $response->getBody()->close();
            }

            $publisher = $app->container()->get(AssetPublisher::class);
            $this->assertMatchesRegularExpression('/^[0-9a-f]{10}$/D', $publisher->contentHash());
            $this->assertSame('v1', $publisher->publish('v1'));
            $this->assertSame('editor', Fs::getFile($this->base . '/public/assets/v1/123/editor.js'));
        } finally {
            $app->shutdown();
        }
    }

    public function testTwoApplicationsInOneProcessDoNotShareContributions(): void
    {
        $oneBase = $this->base . '/one';
        $twoBase = $this->base . '/two';
        $this->seedApp($oneBase);
        $this->seedApp($twoBase);

        $one = App::create($oneBase, false)->addAssetSource('editor', $this->editorAssets($oneBase));
        $two = App::create($twoBase, false)->addAssetSource('audit', $this->auditAssets($twoBase));
        $one->boot();
        $two->boot();

        try {
            $oneSources = $one->container()->get(AssetSources::class);
            $twoSources = $two->container()->get(AssetSources::class);

            $this->assertTrue($oneSources->has('editor'));
            $this->assertFalse($oneSources->has('audit'));
            $this->assertTrue($twoSources->has('audit'));
            $this->assertFalse($twoSources->has('editor'));
            $this->assertSameDirectories(['one' => $oneBase . '/assets', 'two' => $twoBase . '/assets'], [
                'one' => $oneSources->get('app'),
                'two' => $twoSources->get('app'),
            ]);
        } finally {
            $one->shutdown();
            $two->shutdown();
        }
    }

    public function testSameModuleDirectoryIsIdempotent(): void
    {
        $this->seedApp($this->base);
        $app = App::create($this->base, false)
            ->addAssetSource('admin', $this->base . '/modules/Admin/assets/')
            ->boot();

        try {
            $this->assertSameDirectories(['admin' => $this->base . '/modules/Admin/assets'], [
                'admin' => $app->container()->get(AssetSources::class)->get('admin'),
            ]);
        } finally {
            $app->shutdown();
        }
    }

    public function testConflictingModuleNamespaceIsRejected(): void
    {
        $this->seedApp($this->base);
        $app = App::create($this->base, false)->addAssetSource('admin', $this->editorAssets($this->base));

        $this->expectException(Ex::class);
        $this->expectExceptionMessage("Asset namespace '@admin' is already registered with a different directory");
        $app->boot();
    }

    public function testConflictingAppNamespaceIsRejected(): void
    {
        $this->seedApp($this->base);
        $app = App::create($this->base, false)->addAssetSource('app', $this->editorAssets($this->base));

        $this->expectException(Ex::class);
        $this->expectExceptionMessage("Asset namespace '@app' is already registered with a different directory");
        $app->boot();
    }

    public function testConflictingPackageNamespacesAreRejected(): void
    {
        $this->seedApp($this->base);
        $app = App::create($this->base, false)->addAssetSource('editor', $this->editorAssets($this->base));

        $this->expectException(Ex::class);
        $this->expectExceptionMessage("Asset namespace '@editor' is already registered with a different directory");
        $app->addAssetSource('editor', $this->auditAssets($this->base));
    }

    public function testContributionAfterBootIsRejected(): void
    {
        $this->seedApp($this->base);
        $app = App::create($this->base, false)->boot();

        try {
            $this->expectException(\LogicException::class);
            $this->expectExceptionMessage('Cannot change the asset sources of a booted app');
            $app->addAssetSource('editor', $this->editorAssets($this->base));
        } finally {
            $app->shutdown();
        }
    }

    public function testCustomAssetSourcesBindingKeepsHistoricalReplacementBehavior(): void
    {
        Fs::ensureDir($this->base);
        $custom = new AssetSources(['custom' => $this->base . '/custom-assets']);
        $app = App::create($this->base, false)
            ->configure(static function (Definitions $di) use ($custom): void {
                $di->rebind(AssetSources::class, $custom);
            })
            ->boot();

        try {
            $this->assertSame($custom, $app->container()->get(AssetSources::class));
        } finally {
            $app->shutdown();
        }
    }

    public function testModuleAssetSourcesBindingKeepsHistoricalReplacementBehavior(): void
    {
        $this->seedModuleWithCustomAssetSources($this->base);
        $app = App::create($this->base, false)->boot();

        try {
            $this->assertSame(['custom' => $this->base . '/custom-assets'], $app->container()->get(AssetSources::class)->all());
        } finally {
            $app->shutdown();
        }
    }

    public function testModuleAssetSourcesBindingCannotBeCombinedWithContributions(): void
    {
        $this->seedApp($this->base);
        $this->seedModuleWithCustomAssetSources($this->base);
        $app = App::create($this->base, false)->addAssetSource('editor', $this->editorAssets($this->base));

        $this->expectException(Ex::class);
        $this->expectExceptionMessage('App::addAssetSource cannot be combined with a custom AssetSources definition');
        $app->boot();
    }

    public function testCustomAssetSourcesBindingCannotBeCombinedWithContributions(): void
    {
        $this->seedApp($this->base);
        $custom = new AssetSources(['custom' => $this->base . '/custom-assets']);
        $app = App::create($this->base, false)
            ->addAssetSource('editor', $this->editorAssets($this->base))
            ->configure(static function (Definitions $di) use ($custom): void {
                $di->rebind(AssetSources::class, $custom);
            });

        $this->expectException(Ex::class);
        $this->expectExceptionMessage('App::addAssetSource cannot be combined with a custom AssetSources definition');
        $app->boot();
    }
}
