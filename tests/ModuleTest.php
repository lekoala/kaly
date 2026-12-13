<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Core\Module;
use Kaly\Core\ModuleConfig;
use Kaly\Core\Paths;
use Kaly\Util\Fs;
use LogicException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

class ModuleTest extends TestCase
{
    public function testModuleConfigIsLimitedToTheConfigurationPhase(): void
    {
        $methods = array_map(
            static fn(ReflectionMethod $method): string => $method->getName(),
            (new ReflectionClass(ModuleConfig::class))->getMethods(),
        );
        sort($methods);

        $this->assertSame(
            [
                'claim',
                'localized',
                'middleware',
                'mount',
                'namespace',
                'paths',
                'priority',
                'resolver',
                'routes',
                'whenAllLoaded',
                'withoutConventionRouting',
            ],
            $methods,
        );
        $this->assertInstanceOf(ModuleConfig::class, new Module(__DIR__ . '/modules/TestModule'));
    }

    public function testAccentedModuleNamespaceKeepsItsFolderSpelling(): void
    {
        $base = sys_get_temp_dir() . '/kaly-module-' . bin2hex(random_bytes(4));
        $directory = $base . '/éclair';
        $this->assertTrue(mkdir($directory, 0o777, true));

        try {
            $this->assertSame('éclair', (new Module($directory))->getNamespace());
        } finally {
            rmdir($directory);
            rmdir($base);
        }
    }

    public function testModulesAreDiscoveredInDeterministicOrder(): void
    {
        $files = Module::findModulesInDir(__DIR__ . '/modules');
        $names = array_map(static fn(string $file): string => basename(dirname($file)), $files);

        $expected = $names;
        sort($expected);

        $this->assertSame($expected, $names);
        $this->assertNotEmpty($names);
    }

    public function testStandaloneModuleHasNoApplicationPaths(): void
    {
        $module = new Module(__DIR__ . '/modules/TestModule');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('not attached to an application');
        $module->paths();
    }

    public function testModuleKeepsTheApplicationPathsItWasLoadedWith(): void
    {
        $paths = new Paths(sys_get_temp_dir() . '/kaly-module-paths');
        $module = new Module(__DIR__ . '/modules/TestModule', $paths);

        $this->assertSame($paths, $module->paths());
    }

    public function testModuleDirectoriesAcceptPathSegments(): void
    {
        $module = new Module(__DIR__ . '/modules/TestModule');
        $dir = Fs::dir(__DIR__ . '/modules/TestModule');

        $this->assertSame($dir, $module->dir());
        $this->assertSame(Fs::join($dir, 'data', 'blog.sqlite'), $module->dir('data', 'blog.sqlite'));
        $this->assertSame(Fs::join($dir, 'src', 'Controller'), $module->srcDir('Controller'));
        $this->assertSame(Fs::join($dir, 'templates', 'posts', 'index.phtml'), $module->templatesDir('posts', 'index.phtml'));
        $this->assertSame(Fs::join($dir, 'assets', 'css', 'blog.css'), $module->assetsDir('css', 'blog.css'));
    }
}
