<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Core\Paths;
use Kaly\Tests\Support\TempDir;
use Kaly\Util\Fs;
use PHPUnit\Framework\TestCase;

final class PathsTest extends TestCase
{
    public function testPathMethodsAcceptOptionalSegments(): void
    {
        $base = sys_get_temp_dir() . '/kaly-paths';
        $paths = new Paths($base);

        $this->assertSame(Fs::dir($base), $paths->base());
        $this->assertSame(Fs::join($base, 'data', 'blog.sqlite'), $paths->base('data', 'blog.sqlite'));
        $this->assertSame(Fs::join($base, 'modules'), $paths->modules());
        $this->assertSame(Fs::join($base, 'modules', 'App'), $paths->modules('App'));
        $this->assertSame(Fs::join($base, 'public'), $paths->public());
        $this->assertSame(Fs::join($base, 'public', 'assets', 'app.css'), $paths->public('assets', 'app.css'));
        $this->assertSame(Fs::join($base, 'resources'), $paths->resources());
        $this->assertSame(Fs::join($base, 'resources', 'lang', 'fr.json'), $paths->resources('lang', 'fr.json'));
        $this->assertSame(Fs::join($base, 'data'), $paths->data());
        $this->assertSame(Fs::join($base, 'data', 'blog.sqlite'), $paths->data('blog.sqlite'));
        $this->assertSame(Fs::join($base, 'assets'), $paths->assets());
        $this->assertSame(Fs::join($base, 'assets', 'app.css'), $paths->assets('app.css'));
        $this->assertSame(Fs::join($base, 'temp'), $paths->temp());
        $this->assertSame(Fs::join($base, 'temp', 'cache'), $paths->temp('cache'));
        $this->assertSame(Fs::join($base, 'temp', 'logs'), $paths->logs());
        $this->assertSame(Fs::join($base, 'temp', 'logs', 'debug.log'), $paths->logs('debug.log'));
    }

    public function testEnsureAllCreatesConventionalDirectories(): void
    {
        $base = sys_get_temp_dir() . '/kaly-paths-' . bin2hex(random_bytes(4));
        $paths = new Paths($base);

        try {
            $paths->ensureAll();

            $this->assertDirectoryExists($paths->public());
            $this->assertDirectoryExists($paths->resources());
            $this->assertDirectoryExists($paths->data());
            $this->assertDirectoryExists($paths->modules());
            $this->assertDirectoryExists($paths->temp());
        } finally {
            TempDir::remove($base);
        }
    }
}
