<?php

declare(strict_types=1);

namespace Kaly\Tests\Contract;

use Kaly\Core\AbstractController;
use Kaly\Core\HttpContext;
use Kaly\Core\HttpCycle;
use Kaly\Ex;
use Kaly\Http\Exception\ForbiddenException;
use Kaly\Http\Exception\HttpException;
use Kaly\Http\Exception\NotFoundException;
use Kaly\Mago\Attribute\Sealed;
use Kaly\Router\RouteGenerationException;
use Kaly\Util\ArgsInputException;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;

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

    /**
     * Stable public classes that are intentionally not final, by inheritance role.
     *
     * @var array<string, list<class-string>>
     */
    private const INHERITANCE_SURFACE = [
        'application abstract extension' => [
            AbstractController::class,
            HttpException::class,
        ],
        'application concrete specialization' => [
            ForbiddenException::class,
            NotFoundException::class,
        ],
        'controlled framework inheritance' => [
            Ex::class,
            HttpContext::class,
        ],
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

    public function testImplementationsKeepTheirAncestorParameterNames(): void
    {
        $symbols = PublicApiSnapshot::collect(dirname(__DIR__, 2) . '/src');
        foreach (array_keys($symbols) as $name) {
            $class = new ReflectionClass($name);
            $ancestors = $class->getInterfaces();
            $parent = $class->getParentClass();
            while ($parent !== false) {
                $ancestors[$parent->getName()] = $parent;
                $parent = $parent->getParentClass();
            }
            foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getDeclaringClass()->getName() !== $name || $method->isConstructor()) {
                    continue;
                }
                foreach ($ancestors as $ancestorName => $ancestor) {
                    if (!$ancestor->hasMethod($method->getName())) {
                        continue;
                    }
                    $inherited = $ancestor->getMethod($method->getName());
                    if (!$inherited->isPublic()) {
                        continue;
                    }
                    $expected = array_map(
                        static fn(ReflectionParameter $parameter): string => $parameter->getName(),
                        $inherited->getParameters(),
                    );
                    $actual = array_map(
                        static fn(ReflectionParameter $parameter): string => $parameter->getName(),
                        $method->getParameters(),
                    );
                    $this->assertSame(
                        $expected,
                        array_slice($actual, 0, count($expected)),
                        "{$name}::{$method->getName()} must keep the parameter names of {$ancestorName}",
                    );
                }
            }
        }
    }

    public function testPublicInheritanceSurfaceIsExplicit(): void
    {
        $symbols = PublicApiSnapshot::collect(dirname(__DIR__, 2) . '/src');
        $nonFinal = [];
        foreach ($symbols as $name => $description) {
            if (($description['kind'] ?? null) !== 'class') {
                continue;
            }
            $modifiers = $description['modifiers'] ?? [];
            if (!is_array($modifiers) || in_array('final', $modifiers, true)) {
                continue;
            }
            $nonFinal[] = $name;
        }
        $expected = array_merge(...array_values(self::INHERITANCE_SURFACE));
        sort($expected);
        sort($nonFinal);
        $this->assertSame($expected, $nonFinal);

        $this->assertSealed(HttpContext::class, [HttpCycle::class]);
        $this->assertSealed(Ex::class, [
            HttpException::class,
            RouteGenerationException::class,
            ArgsInputException::class,
        ]);
        foreach ([AbstractController::class, HttpException::class, NotFoundException::class, ForbiddenException::class] as $open) {
            $this->assertSame(
                [],
                new ReflectionClass($open)->getAttributes(Sealed::class),
                "{$open} is an application extension base and must stay open",
            );
        }
        $this->assertTrue(new ReflectionProperty(AbstractController::class, 'request')->isReadOnly());
    }

    /**
     * @param class-string $class
     * @param list<class-string> $expected
     */
    private function assertSealed(string $class, array $expected): void
    {
        $attributes = new ReflectionClass($class)->getAttributes(Sealed::class);
        $this->assertCount(1, $attributes, "{$class} must declare one Sealed contract");
        $actual = $attributes[0]->newInstance()->classes;
        sort($expected);
        sort($actual);
        $this->assertSame($expected, $actual, "{$class} Sealed contract must match its framework specializations");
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
