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
    /**
     * Declaration builders may expose state fields and fluent setters with the
     * same name. Other collisions would make a forgotten pair of parentheses
     * mutate where a read is expected. Keep keys and names sorted.
     *
     * @var array<string, list<string>>
     */
    private const FLUENT_DECLARATION_COLLISIONS = [
        \Kaly\Router\RouteDefinition::class => ['defaults', 'name', 'priority'],
    ];

    public function testOnlyDeclarationBuildersSharePropertyAndMethodNames(): void
    {
        $symbols = PublicApiSnapshot::collect(dirname(__DIR__, 2) . '/src');
        $collisions = [];
        foreach ($symbols as $class => $description) {
            $properties = $description['properties'] ?? [];
            $methods = $description['methods'] ?? [];
            if (!is_array($properties) || !is_array($methods)) {
                continue;
            }
            $shared = array_values(array_intersect(array_keys($properties), array_keys($methods)));
            if ($shared === []) {
                continue;
            }
            sort($shared);
            $collisions[$class] = $shared;
        }
        ksort($collisions);

        $expected = self::FLUENT_DECLARATION_COLLISIONS;

        $this->assertSame($expected, $collisions);
    }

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
