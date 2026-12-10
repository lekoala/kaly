<?php

declare(strict_types=1);

namespace Kaly\Tests\Contract;

use PHPUnit\Framework\TestCase;

/**
 * The committed snapshot is the shape of the promised public API. A diff here
 * is a contract review, not an accident: update it with `php tools/public-api.php --dump`
 * once the change is understood.
 */
class PublicApiTest extends TestCase
{
    public function testTheCommittedSnapshotMatchesTheSource(): void
    {
        $fixture = __DIR__ . '/fixtures/public-api.json';
        $this->assertFileExists($fixture, 'Run `php tools/public-api.php --dump` to create the public API snapshot');
        $expected = file_get_contents($fixture);
        $this->assertIsString($expected);

        $actual = PublicApiSnapshot::json(dirname(__DIR__, 2) . '/src');

        $this->assertSame($expected, $actual, 'The public API changed: review the diff, then run `php tools/public-api.php --dump`');
    }
}
