<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Core\App;
use Kaly\Core\ErrorHandler;
use Kaly\Core\ErrorViewInterface;
use Kaly\Core\HttpContext;
use Kaly\Di\Definitions;
use Kaly\Tests\Mocks\StaticRenderer;
use Kaly\Tests\Support\TempDir;
use Kaly\Tpl\ViewEngine;
use Kaly\Util\Fs;
use Kaly\View\Adapter\KalyTplRenderer;
use Kaly\View\RendererInterface;
use Kaly\View\View;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

final class DefaultRendererTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kaly-default-renderer-' . uniqid();
        Fs::ensureDir($this->base . '/modules/App/templates');
        Fs::ensureDir($this->base . '/temp');
    }

    protected function tearDown(): void
    {
        TempDir::remove($this->base);
        ErrorHandler::restoreDefaults();
    }

    public function testKalyTplIsTheDefaultRendererAndModuleTemplatesWin(): void
    {
        $app = $this->fixtureApp(['page.phtml' => 'module page']);

        $response = $app->handle(new ServerRequest('GET', '/page'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('module page', (string) $response->getBody());
    }

    public function testDefaultEngineDebugFollowsAppDebug(): void
    {
        $app = $this->fixtureApp(['page.phtml' => 'module page'])->debug();
        $app->boot();

        $renderer = $app->container()->get(RendererInterface::class);
        $this->assertInstanceOf(KalyTplRenderer::class, $renderer);
        $engineProperty = new \ReflectionProperty($renderer, 'engine');
        $engine = $engineProperty->getValue($renderer);
        $this->assertInstanceOf(ViewEngine::class, $engine);
        $debugProperty = new \ReflectionProperty($engine, 'debug');

        $this->assertTrue($debugProperty->getValue($engine));
    }

    public function testModuleLayoutComposesWithoutRepeatingTheTemplateRoot(): void
    {
        $app = $this->fixtureApp([
            'page-with-layout.phtml' => "<?php \$v->layout('layout'); ?>module page",
            'layout.phtml' => 'layout[<?= $v->content() ?>]',
        ]);

        $response = $app->handle(new ServerRequest('GET', '/layout'));

        $this->assertSame('layout[module page]', (string) $response->getBody());
    }

    public function testExplicitlyNamespacedTemplatesStillTargetTheirModule(): void
    {
        $app = $this->fixtureApp(['page.phtml' => 'app page'], otherTemplates: ['page.phtml' => 'other page']);

        $response = $app->handle(new ServerRequest('GET', '/explicit'));

        $this->assertSame('other page', (string) $response->getBody());
    }

    public function testModuleFirstResolutionSelectsANonRootModuleTemplate(): void
    {
        $app = $this->fixtureApp([], otherTemplates: ['page.phtml' => 'other page']);
        $this->writeRoutedModuleConfig('Other', mount: 'other');

        $response = $app->handle(new ServerRequest('GET', '/other/page'));

        $this->assertSame('other page', (string) $response->getBody());
    }

    public function testModuleFirstUsesTheModuleIdRatherThanItsCustomNamespace(): void
    {
        $app = $this->fixtureApp([], otherTemplates: ['page.phtml' => 'other page']);
        $this->writeRoutedModuleConfig('Other', "\$module->namespace('Vendor\\\\Application');", 'other');

        $response = $app->handle(new ServerRequest('GET', '/other/page'));

        $this->assertSame('other page', (string) $response->getBody());
    }

    public function testModuleFirstUsesTheExactModuleIdWhenNamespacesAreShared(): void
    {
        $app = $this->fixtureApp(['page.phtml' => 'app page'], configBody: "\$module->namespace('Shared');", otherTemplates: [
            'page.phtml' => 'other page',
        ]);
        $this->writeRoutedModuleConfig('Other', "\$module->namespace('Shared');", 'other');

        $appResponse = $app->handle(new ServerRequest('GET', '/page'));
        $otherResponse = $app->handle(new ServerRequest('GET', '/other/page'));

        $this->assertSame('app page', (string) $appResponse->getBody());
        $this->assertSame('other page', (string) $otherResponse->getBody());
    }

    public function testAMissingModuleTemplateDoesNotFallBackToTheRootModule(): void
    {
        Fs::ensureDir($this->base . '/modules/Other/templates');
        $app = $this->fixtureApp(['page.phtml' => 'app page']);
        $this->writeRoutedModuleConfig('Other', mount: 'other');

        $response = $app->handle(new ServerRequest('GET', '/other/page'));

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringNotContainsString('app page', (string) $response->getBody());
    }

    public function testModuleFirstResolutionAppliesToLatte(): void
    {
        Fs::ensureDir($this->base . '/latte-root');
        Fs::putFile($this->base . '/latte-root/page.latte', 'latte root');
        $app = $this->fixtureApp(['page.latte' => 'latte module'], configBody: <<<'PHP'
            $engine = new \Latte\Engine();
            $engine->setLoader(new \Latte\Loaders\FileLoader($module->paths()->base('latte-root')));
            $di->instance(RendererInterface::class, new \Kaly\View\Adapter\LatteRenderer($engine));
            PHP);

        $response = $app->handle(new ServerRequest('GET', '/latte'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('latte module', (string) $response->getBody());
    }

    public function testModuleFirstResolutionAppliesToTwig(): void
    {
        Fs::ensureDir($this->base . '/twig-root');
        Fs::putFile($this->base . '/twig-root/page.twig', 'twig root');
        $app = $this->fixtureApp(['page.twig' => 'twig module'], configBody: <<<'PHP'
            $twig = new \Twig\Environment(new \Twig\Loader\FilesystemLoader($module->paths()->base('twig-root')));
            $di->instance(RendererInterface::class, new \Kaly\View\Adapter\TwigRenderer($twig));
            PHP);

        $response = $app->handle(new ServerRequest('GET', '/twig'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('twig module', (string) $response->getBody());
    }

    public function testAnExplicitModuleRendererWinsOverTheDefault(): void
    {
        $app = $this->fixtureApp(['page.phtml' => 'module page'], configBody: <<<'PHP'
            $di->instance(RendererInterface::class, new StaticRenderer('custom page'));
            PHP);

        $response = $app->handle(new ServerRequest('GET', '/page'));

        $this->assertSame('custom page', (string) $response->getBody());
    }

    public function testModuleFirstDoesNotFallBackToAnExplicitEngineRoot(): void
    {
        Fs::ensureDir($this->base . '/custom-templates');
        Fs::putFile($this->base . '/custom-templates/page.phtml', 'shared page');
        $app = $this->fixtureApp([], configBody: <<<'PHP'
            $di->instance(RendererInterface::class, new KalyTplRenderer(new ViewEngine($module->paths()->base('custom-templates'))));
            PHP);

        $response = $app->handle(new ServerRequest('GET', '/page'));

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringNotContainsString('shared page', (string) $response->getBody());
    }

    public function testAConfigureHookCanStillSetTheRenderer(): void
    {
        $app = $this->fixtureApp(['page.phtml' => 'module page']);
        $app->configure(static function (Definitions $di): void {
            $di->instance(RendererInterface::class, new StaticRenderer('hook page'));
        });

        $response = $app->handle(new ServerRequest('GET', '/page'));

        $this->assertSame('hook page', (string) $response->getBody());
    }

    public function testDefaultRendererUsesTheContainerViewEngine(): void
    {
        $app = $this->fixtureApp(['page.phtml' => 'module page']);
        $app->boot();

        $engine = $app->container()->get(ViewEngine::class);
        $renderer = $app->container()->get(RendererInterface::class);
        $this->assertInstanceOf(KalyTplRenderer::class, $renderer);
        $engineProperty = new \ReflectionProperty($renderer, 'engine');

        $this->assertSame($engine, $engineProperty->getValue($renderer));
    }

    public function testViewEngineCallbacksCustomizeTheDefaultEngine(): void
    {
        $app = $this->fixtureApp(['page.phtml' => '<?= $engineCallback ?>'], configBody: <<<'PHP'
            $di->callback(
                ViewEngine::class,
                static fn(ViewEngine $view) => $view->addGlobal('engineCallback', 'callback configured'),
            );
            PHP);

        $response = $app->handle(new ServerRequest('GET', '/page'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('callback configured', (string) $response->getBody());
    }

    public function testAnExplicitViewEngineIsUsedByTheDefaultRenderer(): void
    {
        Fs::ensureDir($this->base . '/custom-templates');
        $app = $this->fixtureApp(['page.phtml' => '<?= $engineSource ?>'], configBody: <<<'PHP'
            $di->factory(
                ViewEngine::class,
                static fn(): ViewEngine => (new ViewEngine($module->paths()->base('custom-templates')))
                    ->addGlobal('engineSource', 'explicit engine'),
            );
            PHP);

        $response = $app->handle(new ServerRequest('GET', '/page'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('explicit engine', (string) $response->getBody());
    }

    public function testTheDefaultViewEngineIsBuiltLazilyOnDemand(): void
    {
        $state = new class {
            public bool $configured = false;
        };
        $app = $this->fixtureApp(['page.phtml' => 'module page']);
        $app->configure(static function (Definitions $di) use ($state): void {
            $di->callback(ViewEngine::class, static function () use ($state): void {
                $state->configured = true;
            });
            $di->instance(RequestHandlerInterface::class, new class implements RequestHandlerInterface {
                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    return new Response();
                }
            });
        });

        $app->boot();

        $this->assertFalse($state->configured);
        $this->assertInstanceOf(ViewEngine::class, $app->container()->get(ViewEngine::class));
        $this->assertTrue($state->configured);
    }

    public function testRouteLessErrorViewsUseTheUnnamespacedEngineRoot(): void
    {
        $app = $this->fixtureApp(['error.phtml' => 'error page'])->debug(false);
        $errorView = new class implements ErrorViewInterface {
            public function view(Throwable $exception, HttpContext $ctx, int $status): View
            {
                return View::of('error');
            }
        };
        $app->configure(static function (Definitions $di) use ($errorView): void {
            $di->instance(ErrorViewInterface::class, $errorView);
        });

        $response = $app->handle((new ServerRequest('GET', '/missing'))->withHeader('Accept', 'text/html'));

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('error page', (string) $response->getBody());
    }

    public function testRoutedErrorViewsKeepTheUnnamespacedEngineRoot(): void
    {
        $app = $this->fixtureApp(['error.phtml' => 'root error'], otherTemplates: ['error.phtml' => 'other error'])->debug(false);
        $this->writeRoutedModuleConfig('Other', mount: 'other');
        $errorView = new class implements ErrorViewInterface {
            public function view(Throwable $exception, HttpContext $ctx, int $status): View
            {
                return View::of('error');
            }
        };
        $app->configure(static function (Definitions $di) use ($errorView): void {
            $di->instance(ErrorViewInterface::class, $errorView);
        });

        $response = $app->handle((new ServerRequest('GET', '/other/fail'))->withHeader('Accept', 'text/html'));

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame('root error', (string) $response->getBody());
    }

    public function testUnsupportedKalyTplNamespacesKeepTheNoRendererBehavior(): void
    {
        Fs::ensureDir($this->base . '/modules/Café/templates');
        Fs::putFile($this->base . '/modules/Café/templates/page.phtml', 'café page');
        $this->writeRoutedModuleConfig('Café');
        $app = App::create($this->base, false);

        $app->boot();

        $this->assertFalse($app->container()->has(RendererInterface::class));
    }

    public function testModuleConfigurationCanReachApplicationPaths(): void
    {
        $app = $this->fixtureApp(['page.phtml' => 'module page'], configBody: <<<'PHP'
            file_put_contents($module->paths()->temp('database-path.txt'), $module->paths()->data('blog.sqlite'));
            PHP);

        $app->boot();

        $this->assertSame($app->paths(), $app->modules()[0]->paths());
        $this->assertSame(Fs::join($this->base, 'data', 'blog.sqlite'), file_get_contents($this->base . '/temp/database-path.txt'));
    }

    /**
     * @param array<string,string> $templates
     * @param array<string,string> $otherTemplates
     */
    private function fixtureApp(array $templates, string $configBody = '', array $otherTemplates = []): App
    {
        $this->writeTemplates($this->base . '/modules/App/templates', $templates);
        $this->writeRoutedModuleConfig('App', $configBody);

        if ($otherTemplates !== []) {
            Fs::ensureDir($this->base . '/modules/Other/templates');
            $this->writeTemplates($this->base . '/modules/Other/templates', $otherTemplates);
            Fs::putFile($this->base . '/modules/Other/config.php', <<<'PHP'
                <?php

                declare(strict_types=1);

                use Kaly\Core\ModuleConfig;
                use Kaly\Di\Definitions;

                return static function (ModuleConfig $module, Definitions $di): void {
                };
                PHP);
        }

        return App::create($this->base, false);
    }

    /**
     * @param array<string,string> $templates
     */
    private function writeTemplates(string $dir, array $templates): void
    {
        foreach ($templates as $name => $content) {
            Fs::putFile($dir . '/' . $name, $content);
        }
    }

    private function writeRoutedModuleConfig(string $moduleName, string $configBody = '', string $mount = '/'): void
    {
        $config = <<<'PHP'
            <?php

            declare(strict_types=1);

            use Kaly\Core\ModuleConfig;
            use Kaly\Di\Definitions;
            use Kaly\Router\Routes;
            use Kaly\Tests\Mocks\StaticRenderer;
            use Kaly\Tests\Mocks\TemplateViewFixture;
            use Kaly\Tpl\ViewEngine;
            use Kaly\View\Adapter\KalyTplRenderer;
            use Kaly\View\RendererInterface;

            return static function (ModuleConfig $module, Definitions $di): void {
            PHP;
        $config .= "\n" . $configBody . "\n";
        $config .= '        $module->mount(' . var_export($mount, true) . ')->routes(function (Routes $routes): void {' . "\n";
        $config .= <<<'PHP'
                    $routes->get('/page', [TemplateViewFixture::class, 'page']);
                    $routes->get('/layout', [TemplateViewFixture::class, 'layout']);
                    $routes->get('/latte', [TemplateViewFixture::class, 'lattePage']);
                    $routes->get('/twig', [TemplateViewFixture::class, 'twigPage']);
                    $routes->get('/explicit', [TemplateViewFixture::class, 'explicit']);
                    $routes->get('/fail', [TemplateViewFixture::class, 'failure']);
                });
            };
            PHP;

        Fs::putFile($this->base . '/modules/' . $moduleName . '/config.php', $config);
    }
}
