<?php

declare(strict_types=1);

namespace Kaly\Tests\Contract;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The generator must be trustworthy before the snapshot can be: it has to
 * record stable members, drop internal ones, and fail on a leak or an
 * undetected signature change.
 */
class PublicApiSnapshotTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/GeneratorFixtures';

    /**
     * @param array<string, array<string, mixed>> $symbols
     * @return array<string, mixed>
     */
    private static function symbol(array $symbols, string $name): array
    {
        self::assertArrayHasKey($name, $symbols);
        $symbol = $symbols[$name];
        self::assertIsArray($symbol);
        return $symbol;
    }

    /**
     * @param array<string, mixed> $symbol
     * @return array<string, string>
     */
    private static function section(array $symbol, string $key): array
    {
        $section = $symbol[$key] ?? [];
        if (!is_array($section)) {
            return [];
        }
        $entries = [];
        foreach ($section as $name => $value) {
            if (is_string($name) && is_string($value)) {
                $entries[$name] = $value;
            }
        }
        return $entries;
    }

    /**
     * @param array<string, mixed> $symbol
     * @return array{templates: list<string>, extends: ?string, implements: ?string, typeAliases: array<string, string>}
     */
    private static function phpdoc(array $symbol): array
    {
        $phpdoc = $symbol['phpdoc'] ?? [];
        $contract = ['templates' => [], 'extends' => null, 'implements' => null, 'typeAliases' => []];
        if (!is_array($phpdoc)) {
            return $contract;
        }
        $templates = $phpdoc['templates'] ?? null;
        if (is_array($templates)) {
            foreach ($templates as $template) {
                if (is_string($template)) {
                    $contract['templates'][] = $template;
                }
            }
        }
        foreach (['extends', 'implements'] as $key) {
            $value = $phpdoc[$key] ?? null;
            if (is_string($value)) {
                $contract[$key] = $value;
            }
        }
        $typeAliases = $phpdoc['typeAliases'] ?? null;
        if (is_array($typeAliases)) {
            foreach ($typeAliases as $name => $type) {
                if (is_string($name) && is_string($type)) {
                    $contract['typeAliases'][$name] = $type;
                }
            }
        }
        return $contract;
    }

    public function testStableMembersAreRecordedAndFinalProtectedMembersAreNot(): void
    {
        $symbols = PublicApiSnapshot::collect(self::FIXTURES . '/Source');
        $stable = self::symbol($symbols, 'Kaly\Tests\Contract\GeneratorFixtures\Source\Stable');

        $this->assertSame("public const VERSION = '1'", self::section($stable, 'constants')['VERSION']);
        $this->assertSame("public string \$name = 'x'", self::section($stable, 'properties')['name']);
        $this->assertSame("public function greeting(string \$name = 'world'): string", self::section($stable, 'methods')['greeting']);

        // A final class cannot be extended, so its protected members are not reachable
        $this->assertArrayNotHasKey('hidden', self::section($stable, 'properties'));
        $this->assertArrayNotHasKey('hiddenMethod', self::section($stable, 'methods'));
    }

    public function testProtectedMembersOfAnExtensibleClassAreRecorded(): void
    {
        $symbols = PublicApiSnapshot::collect(self::FIXTURES . '/Source');
        $extensible = self::symbol($symbols, 'Kaly\Tests\Contract\GeneratorFixtures\Source\Extensible');

        $this->assertSame("protected string \$state = 'idle'", self::section($extensible, 'properties')['state']);
        $this->assertSame('protected function hook(): void', self::section($extensible, 'methods')['hook']);
    }

    public function testPropertyHooksAndAsymmetryAreSeparatedFromTheContract(): void
    {
        $symbols = PublicApiSnapshot::collect(self::FIXTURES . '/Source');
        $surface = self::symbol($symbols, 'Kaly\Tests\Contract\GeneratorFixtures\Source\PropertySurface');
        $properties = self::section($surface, 'properties');

        $this->assertSame("public string \$stored = 'x'", $properties['stored']);
        $this->assertSame("public private(set) string \$controlled = 'y'", $properties['controlled']);
        $this->assertSame("public protected(set) string \$inherited = 'z'", $properties['inherited']);
        $this->assertSame('public string $derived { get; }', $properties['derived']);
        $this->assertSame('public private(set) string $lazy', $properties['lazy']);
        $this->assertSame('public string $projected { get; }', $properties['projected']);

        $implementation = self::section($surface, 'propertyImplementation');
        $this->assertSame('virtual; hooks: get', $implementation['derived']);
        $this->assertSame('stored; hooks: get', $implementation['lazy']);
        $this->assertSame('virtual; hooks: get', $implementation['projected']);
        $this->assertArrayNotHasKey('stored', $implementation);
    }

    public function testInternalAndExperimentalClassesAreExcluded(): void
    {
        $symbols = PublicApiSnapshot::collect(self::FIXTURES . '/Source');

        $this->assertArrayNotHasKey('Kaly\Tests\Contract\GeneratorFixtures\Source\InternalThing', $symbols);
        $this->assertArrayNotHasKey('Kaly\Tests\Contract\GeneratorFixtures\Source\ExperimentalThing', $symbols);
    }

    public function testAnInternalTypeInAStableSignatureFailsTheSnapshot(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('references internal or experimental');

        PublicApiSnapshot::collect(self::FIXTURES . '/Leak/Source');
    }

    public function testTheRealSourceHasNoInternalLeak(): void
    {
        $this->assertSame([], PublicApiSnapshot::internalLeaks(dirname(__DIR__, 2) . '/src'));
    }

    public function testTheDeclaredExperimentalSymbolIsExcluded(): void
    {
        $symbols = PublicApiSnapshot::collect(dirname(__DIR__, 2) . '/src');

        $this->assertArrayNotHasKey(\Kaly\Core\Preload::class, $symbols);
    }

    public function testASignatureChangeIsVisibleInTheSnapshot(): void
    {
        $before = PublicApiSnapshot::json(self::FIXTURES . '/SignatureV1/Source');
        $after = PublicApiSnapshot::json(self::FIXTURES . '/SignatureV2/Source');

        $this->assertNotSame($before, $after);
        $this->assertStringContainsString('public function greet(string $name): string', $before);
        $this->assertStringContainsString('public function greet(?string $name = null): string', $after);
    }

    public function testRealPublicHookedPropertiesAreVirtual(): void
    {
        $symbols = PublicApiSnapshot::collect(dirname(__DIR__, 2) . '/src');
        foreach ($symbols as $class => $symbol) {
            $implementation = $symbol['propertyImplementation'] ?? [];
            if (!is_array($implementation)) {
                continue;
            }
            foreach ($implementation as $property => $shape) {
                $this->assertStringNotContainsString(
                    'stored; hooks:',
                    is_string($shape) ? $shape : '',
                    "{$class}::\${$property} hooks its own storage instead of a dedicated internal field",
                );
            }
        }
    }

    public function testContractualPhpDocIsCapturedWithoutDescriptions(): void
    {
        $symbols = PublicApiSnapshot::collect(self::FIXTURES . '/Source');

        $doc = self::symbol($symbols, 'Kaly\Tests\Contract\GeneratorFixtures\Source\Doc');
        $phpdoc = self::phpdoc($doc);
        $this->assertSame(['T of object'], $phpdoc['templates']);
        $this->assertSame('IteratorAggregate<int, T>', $phpdoc['implements']);
        $this->assertSame(
            [
                'ItemList' => 'list<T>',
                'ItemShape' => 'array{ id: int, label: string }',
            ],
            $phpdoc['typeAliases'],
        );

        $properties = self::section($doc, 'properties');
        $this->assertStringEndsWith('// @var list<T>', $properties['items']);

        $methods = self::section($doc, 'methods');
        $this->assertStringEndsWith('// @param list<T> $items; @return list<T>', $methods['fill']);
        $this->assertStringEndsWith('// @return ArrayIterator<int, T>', $methods['getIterator']);
        $this->assertStringEndsWith('// @param ItemList $items; @param ItemShape $shape; @return ItemList', $methods['aliases']);
        $this->assertStringEndsWith(
            '// @param Closure(RuntimeException, string): void $hook; @param null|callable(string): int $predicate; '
            . '@param array<string, Closure(int): string> $formatters; @return Closure(bool): string',
            $methods['callbacks'],
        );
    }

    public function testGenericAncestryIsCaptured(): void
    {
        $symbols = PublicApiSnapshot::collect(self::FIXTURES . '/Source');
        $child = self::symbol($symbols, 'Kaly\Tests\Contract\GeneratorFixtures\Source\DocChild');

        $this->assertSame('DocBase<\stdClass>', self::phpdoc($child)['extends']);
    }

    /**
     * Opt-in globals cannot be reflected: the file declares d()/dd(), which
     * collide with Symfony VarDumper in a development process. Their source
     * signatures are guarded here instead.
     */
    public function testOptInDebugFunctionsKeepTheirSignatures(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/src/Debug/functions.php');
        $this->assertIsString($source);

        $this->assertStringContainsString('function d(...$vars): void', $source);
        $this->assertStringContainsString('function dd(...$vars): never', $source);
    }
}
