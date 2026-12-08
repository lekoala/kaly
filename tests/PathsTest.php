<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Core\Paths;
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
        $this->assertSame(Fs::join($base, 'public'), $paths->publicDir());
        $this->assertSame(Fs::join($base, 'public', 'assets', 'app.css'), $paths->publicDir('assets', 'app.css'));
        $this->assertSame(Fs::join($base, 'resources'), $paths->resources());
        $this->assertSame(Fs::join($base, 'resources', 'lang', 'fr.json'), $paths->resources('lang', 'fr.json'));
        $this->assertSame(Fs::join($base, 'assets'), $paths->assets());
        $this->assertSame(Fs::join($base, 'assets', 'app.css'), $paths->assets('app.css'));
        $this->assertSame(Fs::join($base, 'temp'), $paths->temp());
        $this->assertSame(Fs::join($base, 'temp', 'cache'), $paths->temp('cache'));
        $this->assertSame(Fs::join($base, 'temp', 'logs'), $paths->logs());
        $this->assertSame(Fs::join($base, 'temp', 'logs', 'debug.log'), $paths->logs('debug.log'));
    }
}
