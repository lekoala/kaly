<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Asset\AssetSources;
use Kaly\Ex;
use PHPUnit\Framework\TestCase;

class AssetSourcesTest extends TestCase
{
    public function testWithAddsASourceImmutably(): void
    {
        $sources = new AssetSources(['app' => '/project/assets']);

        $extended = $sources->with('admin', '/package/admin/assets/');

        $this->assertNotSame($sources, $extended);
        $this->assertSame(['app' => '/project/assets'], $sources->all());
        $this->assertSame(
            [
                'app' => '/project/assets',
                'admin' => '/package/admin/assets',
            ],
            $extended->all(),
        );
    }

    public function testSameNormalizedDirectoryIsIdempotent(): void
    {
        $sources = new AssetSources(['admin' => '/package/admin/assets']);

        $this->assertSame($sources, $sources->with('admin', '/package/admin/assets//'));
    }

    public function testMixedSeparatorsAreIdempotentOnWindows(): void
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            $this->markTestSkipped('Both separators are only equivalent on Windows');
        }
        $sources = new AssetSources(['admin' => 'C:\\package\\admin/assets']);

        $this->assertSame($sources, $sources->with('admin', 'C:/package/admin\\assets/'));
        $this->assertSame('C:\\package\\admin/assets', $sources->get('admin'));
    }

    public function testBackslashIsPartOfTheNameOutsideWindows(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('A backslash is a separator on Windows');
        }
        $sources = new AssetSources(['admin' => '/package/admin\\assets']);

        $this->expectException(Ex::class);
        $this->expectExceptionMessage("Asset namespace '@admin' is already registered with a different directory");
        $sources->with('admin', '/package/admin/assets');
    }

    public function testConflictingDirectoryIsRejected(): void
    {
        $sources = new AssetSources(['admin' => '/package/admin/assets']);

        $this->expectException(Ex::class);
        $this->expectExceptionMessage("Asset namespace '@admin' is already registered with a different directory");
        $sources->with('admin', '/other/admin/assets');
    }

    public function testInvalidNamespaceIsRejected(): void
    {
        $sources = new AssetSources();

        $this->expectException(Ex::class);
        $this->expectExceptionMessage("Invalid asset namespace 'Admin'");
        $sources->with('Admin', '/package/admin/assets');
    }
}
