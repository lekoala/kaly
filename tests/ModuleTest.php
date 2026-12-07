<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Core\Module;
use PHPUnit\Framework\TestCase;

class ModuleTest extends TestCase
{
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
}
