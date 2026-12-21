<?php

declare(strict_types=1);

namespace Kaly\Tests\Contract;

use BackedEnum;
use JsonException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionEnum;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;
use ReflectionType;
use RuntimeException;
use SplFileInfo;
use UnitEnum;

/**
 * The shape of the promised public API, extracted from src/.
 *
 * This is a development tool, not an API analysis library: it records the
 * symbols an application can rely on, so that a signature change is visible in
 * a diff and in CI. Behavior is covered by the contract tests, not here.
 *
 * Only stable symbols are recorded. An `@internal` class or member is plumbing
 * and may change in any release; an experimental symbol is excluded too (see
 * EXPERIMENTAL). Protected members of a final class are not reachable by a
 * subclass, so only public members are recorded there.
 *
 * Signatures are strings on purpose: one line per symbol reads well in a diff,
 * and nothing consumes the snapshot beyond comparing it.
 */
final class PublicApiSnapshot
{
    /**
     * Explicitly experimental symbols, never part of the promise. Keep in sync
     * with docs/versioning.md.
     *
     * @var array<class-string, true>
     */
    private const EXPERIMENTAL = [
        \Kaly\Core\Preload::class => true,
        \Kaly\Core\Feedback\Flash::class => true,
        \Kaly\Core\Feedback\Message::class => true,
        \Kaly\Core\Feedback\MessageType::class => true,
    ];

    /**
     * @return array<class-string, array<string, mixed>>
     */
    public static function collect(string $srcDir): array
    {
        [$symbols] = self::surface($srcDir);
        $leaks = self::internalLeaks($srcDir);
        if ($leaks !== []) {
            [$owner, $symbol] = $leaks[0];
            throw new RuntimeException("Stable symbol '{$owner}' references internal or experimental '{$symbol}'");
        }
        ksort($symbols);
        return $symbols;
    }

    /**
     * Every stable signature that references a symbol which is not promised.
     * The comparison is on the signature strings, never on the serialized
     * JSON: JSON escapes the namespace separators and would hide the leak.
     *
     * @return list<array{string, string}>
     */
    public static function internalLeaks(string $srcDir): array
    {
        [$symbols, $excluded] = self::surface($srcDir);
        $leaks = [];
        foreach ($symbols as $owner => $description) {
            // Ancestry through an internal base is allowed: the public class
            // keeps its own contract and can be used without naming the base.
            // What must not leak is a type in a member signature or type alias.
            $phpdoc = $description['phpdoc'] ?? [];
            $typeAliases = is_array($phpdoc) ? $phpdoc['typeAliases'] ?? [] : [];
            $shape = self::flatten([
                'methods' => $description['methods'] ?? [],
                'properties' => $description['properties'] ?? [],
                'constants' => $description['constants'] ?? [],
                'typeAliases' => $typeAliases,
            ]);
            foreach ($excluded as $symbol) {
                $pattern = '/(?<![A-Za-z0-9_\\\\])' . preg_quote($symbol, '/') . '(?![A-Za-z0-9_])/';
                if (preg_match($pattern, $shape) === 1) {
                    $leaks[$owner . "\0" . $symbol] = [$owner, $symbol];
                }
            }
        }
        return array_values($leaks);
    }

    /**
     * @return array{array<class-string, array<string, mixed>>, list<string>}
     */
    private static function surface(string $srcDir): array
    {
        $symbols = [];
        $excluded = [];
        foreach (self::declaredNames($srcDir) as $name) {
            if (!class_exists($name) && !interface_exists($name) && !trait_exists($name) && !enum_exists($name)) {
                throw new RuntimeException("Declared symbol '{$name}' cannot be loaded");
            }
            $class = enum_exists($name) ? new ReflectionEnum($name) : new ReflectionClass($name);
            if (self::isExcluded($class)) {
                $excluded[] = $name;
                continue;
            }
            $symbols[$name] = self::describe($class);
        }
        ksort($symbols);
        return [$symbols, $excluded];
    }

    /**
     * A plain text view of a description. Signature strings carry single
     * backslashes, unlike their JSON encoding.
     */
    private static function flatten(mixed $value): string
    {
        if (is_string($value)) {
            return $value . "\n";
        }
        if (is_array($value)) {
            $text = '';
            foreach ($value as $key => $item) {
                if (is_string($key)) {
                    $text .= $key . "\n";
                }
                $text .= self::flatten($item);
            }
            return $text;
        }
        return '';
    }

    /**
     * @throws JsonException
     */
    public static function json(string $srcDir): string
    {
        return (
            json_encode(self::collect($srcDir), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
            . "\n"
        );
    }

    /**
     * @param ReflectionClass<object> $class
     * @return array<string, mixed>
     */
    private static function describe(ReflectionClass $class): array
    {
        $description = [
            'kind' => self::kind($class),
        ];

        $modifiers = [];
        if ($class->isAbstract() && !$class->isInterface()) {
            $modifiers[] = 'abstract';
        }
        if ($class->isFinal() && !$class->isEnum()) {
            $modifiers[] = 'final';
        }
        if ($class->isReadOnly()) {
            $modifiers[] = 'readonly';
        }
        if ($modifiers !== []) {
            $description['modifiers'] = $modifiers;
        }

        if ($class->isInterface()) {
            $description['extends'] = self::sortedNames($class->getInterfaceNames());
        } else {
            $parent = $class->getParentClass();
            if ($parent !== false) {
                $description['extends'] = $parent->getName();
            }
            $interfaces = self::sortedNames($class->getInterfaceNames());
            if ($class->isEnum()) {
                // Implicit for every enum, the 'backed' field carries the difference
                $interfaces = array_values(array_diff($interfaces, [UnitEnum::class, BackedEnum::class]));
            }
            if ($interfaces !== []) {
                $description['implements'] = $interfaces;
            }
            $traits = self::sortedNames($class->getTraitNames());
            if ($traits !== []) {
                $description['traits'] = $traits;
            }
        }

        $phpdoc = PublicApiDoc::classContract($class->getDocComment());
        if ($phpdoc !== []) {
            $description['phpdoc'] = $phpdoc;
        }
        $templates = PublicApiDoc::templateNames($phpdoc['templates'] ?? []);
        $typeAliases = array_keys($phpdoc['typeAliases'] ?? []);

        if ($class instanceof ReflectionEnum) {
            if ($class->isBacked()) {
                $description['backed'] = (string) $class->getBackingType();
            }
            $cases = [];
            foreach ($class->getCases() as $case) {
                $signature = 'case ' . $case->getName();
                if ($case instanceof \ReflectionEnumBackedCase) {
                    $signature .= ' = ' . self::value($case->getBackingValue());
                }
                $cases[$case->getName()] = $signature;
            }
            if ($cases !== []) {
                $description['cases'] = $cases;
            }
        }

        $constants = self::constants($class, $templates, $typeAliases);
        if ($constants !== []) {
            $description['constants'] = $constants;
        }

        $properties = self::properties($class, $templates, $typeAliases);
        if ($properties !== []) {
            $description['properties'] = $properties;
        }

        $propertyImplementation = self::propertyImplementation($class);
        if ($propertyImplementation !== []) {
            // Informational: how the public property contract is implemented,
            // not a promised shape of its own.
            $description['propertyImplementation'] = $propertyImplementation;
        }

        $methods = self::methods($class, $templates, $typeAliases);
        if ($methods !== []) {
            $description['methods'] = $methods;
        }

        return $description;
    }

    /**
     * @param ReflectionClass<object> $class
     */
    private static function kind(ReflectionClass $class): string
    {
        if ($class->isInterface()) {
            return 'interface';
        }
        if ($class->isTrait()) {
            return 'trait';
        }
        if ($class->isEnum()) {
            return 'enum';
        }
        return 'class';
    }

    /**
     * @param ReflectionClass<object> $class
     * @param list<string> $templates
     * @param list<string> $typeAliases
     * @return array<string, string>
     */
    private static function constants(ReflectionClass $class, array $templates, array $typeAliases): array
    {
        $constants = [];
        foreach ($class->getReflectionConstants() as $constant) {
            if ($constant->isEnumCase() || !self::declares($class, $constant)) {
                continue;
            }
            if (!self::isRecorded($class, $constant)) {
                continue;
            }
            $constants[$constant->getName()] = self::constantSignature($constant, $templates, $typeAliases);
        }
        ksort($constants);
        return $constants;
    }

    /**
     * @param ReflectionClass<object> $class
     * @param list<string> $templates
     * @param list<string> $typeAliases
     * @return array<string, string>
     */
    private static function properties(ReflectionClass $class, array $templates, array $typeAliases): array
    {
        $properties = [];
        foreach ($class->getProperties() as $property) {
            if (!self::declares($class, $property)) {
                continue;
            }
            // Implicit on every enum, 'backed' and 'cases' carry the contract
            if ($class->isEnum() && $property->getName() === 'name') {
                continue;
            }
            if (!self::isRecorded($class, $property)) {
                continue;
            }
            $properties[$property->getName()] = self::propertySignature($property, $templates, $typeAliases);
        }
        ksort($properties);
        return $properties;
    }

    /**
     * @param ReflectionClass<object> $class
     * @param list<string> $templates
     * @param list<string> $typeAliases
     * @return array<string, string>
     */
    private static function methods(ReflectionClass $class, array $templates, array $typeAliases): array
    {
        $methods = [];
        foreach ($class->getMethods() as $method) {
            if (!self::declares($class, $method)) {
                continue;
            }
            // Implicit on every enum, the cases themselves carry the contract
            if ($class->isEnum() && in_array($method->getName(), ['cases', 'from', 'tryFrom'], true)) {
                continue;
            }
            if (!self::isRecorded($class, $method)) {
                continue;
            }
            $methods[$method->getName()] = self::methodSignature($method, $templates, $typeAliases);
        }
        ksort($methods);
        return $methods;
    }

    /**
     * Hook and storage details behind public properties. Changing these can
     * affect reflection, references or serialization, but is not automatically
     * a public contract break when the property signature is unchanged.
     *
     * @param ReflectionClass<object> $class
     * @return array<string, string>
     */
    private static function propertyImplementation(ReflectionClass $class): array
    {
        $implementations = [];
        foreach ($class->getProperties() as $property) {
            if (!self::declares($class, $property) || !self::isRecorded($class, $property)) {
                continue;
            }
            if ($class->isEnum() && $property->getName() === 'name') {
                continue;
            }
            $hooks = $property->getHooks();
            if ($hooks === []) {
                continue;
            }
            $names = array_keys($hooks);
            sort($names);
            $implementations[$property->getName()] = ($property->isVirtual() ? 'virtual' : 'stored') . '; hooks: ' . implode(', ', $names);
        }
        ksort($implementations);
        return $implementations;
    }

    /**
     * @param ReflectionClass<object> $class
     */
    private static function declares(ReflectionClass $class, ReflectionClassConstant|ReflectionProperty|ReflectionMethod $member): bool
    {
        $declaring = $member->getDeclaringClass();
        // Members of a public ancestor are recorded on that ancestor. Members
        // of an internal ancestor exist only through this public class, so
        // they belong to its effective contract.
        return $declaring->getName() === $class->getName() || self::isExcluded($declaring);
    }

    /**
     * Public members always belong to the surface. A protected member is part
     * of the contract only when a subclass can reach it, which excludes final
     * classes and enums.
     */
    /**
     * @param ReflectionClass<object> $class
     */
    private static function isRecorded(ReflectionClass $class, ReflectionClassConstant|ReflectionProperty|ReflectionMethod $member): bool
    {
        if (self::hasTag($member->getDocComment(), '@internal')) {
            return false;
        }
        if ($member->isPublic()) {
            return true;
        }
        return $member->isProtected() && !$class->isFinal() && !$class->isEnum() && !$class->isInterface();
    }

    /**
     * @param list<string> $templates
     * @param list<string> $typeAliases
     */
    private static function constantSignature(ReflectionClassConstant $constant, array $templates, array $typeAliases): string
    {
        $parts = [];
        if ($constant->isFinal()) {
            $parts[] = 'final';
        }
        $parts[] = self::visibility($constant);
        $signature = implode(' ', $parts) . ' const ';
        $type = $constant->getType();
        if ($type !== null) {
            $signature .= self::type($type, $constant->getDeclaringClass()) . ' ';
        }
        return (
            $signature
            . $constant->getName()
            . ' = '
            . self::value($constant->getValue())
            . PublicApiDoc::varContract($constant->getDocComment(), $templates, $typeAliases)
        );
    }

    /**
     * @param list<string> $templates
     * @param list<string> $typeAliases
     */
    private static function propertySignature(ReflectionProperty $property, array $templates, array $typeAliases): string
    {
        $parts = [self::visibility($property)];
        if ($property->isStatic()) {
            $parts[] = 'static';
        }
        if ($property->isReadOnly()) {
            $parts[] = 'readonly';
        } elseif ($property->isPrivateSet()) {
            $parts[] = 'private(set)';
        } elseif ($property->isProtectedSet()) {
            $parts[] = 'protected(set)';
        }
        $signature = implode(' ', $parts) . ' ';
        $type = $property->getType();
        if ($type !== null) {
            $signature .= self::type($type, $property->getDeclaringClass()) . ' ';
        }
        $signature .= '$' . $property->getName();
        if ($property->hasDefaultValue()) {
            $signature .= ' = ' . self::value($property->getDefaultValue());
        }
        // A virtual property without a set hook is read-only from the outside.
        if ($property->isVirtual() && !$property->hasHook(\PropertyHookType::Set)) {
            $signature .= ' { get; }';
        }
        return $signature . PublicApiDoc::varContract($property->getDocComment(), $templates, $typeAliases);
    }

    /**
     * @param list<string> $templates
     * @param list<string> $typeAliases
     */
    private static function methodSignature(ReflectionMethod $method, array $templates, array $typeAliases): string
    {
        $parts = [];
        if ($method->isAbstract()) {
            $parts[] = 'abstract';
        }
        if ($method->isFinal()) {
            $parts[] = 'final';
        }
        $parts[] = self::visibility($method);
        if ($method->isStatic()) {
            $parts[] = 'static';
        }
        $parameters = [];
        foreach ($method->getParameters() as $parameter) {
            $parameters[] = self::parameterSignature($parameter);
        }
        $signature =
            implode(' ', $parts)
            . ' function '
            . ($method->returnsReference() ? '&' : '')
            . $method->getName()
            . '('
            . implode(', ', $parameters)
            . ')';
        $return = $method->getReturnType();
        if ($return !== null) {
            $signature .= ': ' . self::type($return, $method->getDeclaringClass());
        }
        $phpdoc = PublicApiDoc::methodContract($method->getDocComment(), $templates, $typeAliases);
        if ($phpdoc !== '') {
            $signature .= ' // ' . $phpdoc;
        }
        return $signature;
    }

    private static function parameterSignature(ReflectionParameter $parameter): string
    {
        $signature = '';
        $type = $parameter->getType();
        if ($type !== null) {
            $signature .= self::type($type, $parameter->getDeclaringClass()) . ' ';
        }
        if ($parameter->isPassedByReference()) {
            $signature .= '&';
        }
        if ($parameter->isVariadic()) {
            $signature .= '...';
        }
        $signature .= '$' . $parameter->getName();
        if ($parameter->isDefaultValueAvailable()) {
            $signature .= ' = ' . self::defaultValue($parameter);
        }
        return $signature;
    }

    /**
     * A native type string, with `self` and `parent` resolved against the
     * declaring class. PHP 8.5 resolves both in reflection strings while
     * earlier versions keep the keyword, so the snapshot must not depend on
     * the runtime version.
     *
     * @param ReflectionClass<object>|null $declaring
     */
    private static function type(ReflectionType $type, ?ReflectionClass $declaring): string
    {
        $string = (string) $type;
        if ($declaring === null) {
            return $string;
        }
        $string = preg_replace('/(?<![A-Za-z0-9_])self(?![A-Za-z0-9_])/', $declaring->getName(), $string) ?? $string;
        $parent = $declaring->getParentClass();
        if ($parent !== false) {
            $string = preg_replace('/(?<![A-Za-z0-9_])parent(?![A-Za-z0-9_])/', $parent->getName(), $string) ?? $string;
        }
        return $string;
    }

    private static function defaultValue(ReflectionParameter $parameter): string
    {
        if ($parameter->isDefaultValueConstant()) {
            return (string) $parameter->getDefaultValueConstantName();
        }
        return self::value($parameter->getDefaultValue());
    }

    private static function value(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value) || is_float($value) || is_string($value)) {
            return var_export($value, true);
        }
        if ($value instanceof UnitEnum) {
            return $value::class . '::' . $value->name;
        }
        if (is_array($value)) {
            $parts = [];
            $list = array_is_list($value);
            foreach ($value as $key => $item) {
                $parts[] = ($list ? '' : self::value($key) . ' => ') . self::value($item);
            }
            return '[' . implode(', ', $parts) . ']';
        }
        return get_debug_type($value);
    }

    private static function visibility(ReflectionClassConstant|ReflectionProperty|ReflectionMethod $member): string
    {
        if ($member->isPublic()) {
            return 'public';
        }
        if ($member->isProtected()) {
            return 'protected';
        }
        return 'private';
    }

    /**
     * @param ReflectionClass<object> $class
     */
    private static function isExcluded(ReflectionClass $class): bool
    {
        if (isset(self::EXPERIMENTAL[$class->getName()])) {
            return true;
        }
        return self::hasTag($class->getDocComment(), '@internal') || self::hasTag($class->getDocComment(), '@experimental');
    }

    private static function hasTag(string|false $docComment, string $tag): bool
    {
        return is_string($docComment) && preg_match('/' . preg_quote($tag, '/') . '\b/', $docComment) === 1;
    }

    /**
     * @param array<class-string> $names
     * @return list<class-string>
     */
    private static function sortedNames(array $names): array
    {
        sort($names);
        return $names;
    }

    /**
     * Symbol names declared under src/. Declarations are read from the tokens so
     * that a file holding functions only (eg: Debug/functions.php) is skipped.
     *
     * @return list<string>
     */
    private static function declaredNames(string $srcDir): array
    {
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($srcDir)) as $file) {
            if ($file instanceof SplFileInfo && $file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        $names = [];
        foreach ($files as $file) {
            $contents = file_get_contents($file);
            if ($contents === false) {
                throw new RuntimeException("Cannot read '{$file}'");
            }
            foreach (self::namesInFile($contents) as $name) {
                $names[$name] = $name;
            }
        }
        ksort($names);
        return array_values($names);
    }

    /**
     * @return list<string>
     */
    private static function namesInFile(string $contents): array
    {
        /** @var array<int, array{0:int,1:string,2:int}|string> $tokens */
        $tokens = token_get_all($contents);
        $namespace = '';
        $names = [];
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if (!is_array($token)) {
                continue;
            }
            if ($token[0] === T_NAMESPACE) {
                $namespace = '';
                for ($j = $i + 1; $j < $count; $j++) {
                    $part = $tokens[$j];
                    if (is_string($part) && ($part === ';' || $part === '{')) {
                        break;
                    }
                    if (is_array($part) && ($part[0] === T_STRING || $part[0] === T_NAME_QUALIFIED || $part[0] === T_NS_SEPARATOR)) {
                        $namespace .= $part[1];
                    }
                }
                continue;
            }
            if (!in_array($token[0], [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true)) {
                continue;
            }
            // `Foo::class` and anonymous classes declare nothing
            $previous = self::adjacentToken($tokens, $i, -1);
            if ($token[0] === T_CLASS && is_array($previous) && ($previous[0] === T_DOUBLE_COLON || $previous[0] === T_NEW)) {
                continue;
            }
            $next = self::adjacentToken($tokens, $i, 1);
            if (is_array($next) && $next[0] === T_STRING) {
                $names[] = ltrim($namespace . '\\' . $next[1], '\\');
            }
        }
        return $names;
    }

    /**
     * @param array<int, array{0:int,1:string,2:int}|string> $tokens
     * @return array{0:int,1:string,2:int}|string|null
     */
    private static function adjacentToken(array $tokens, int $index, int $direction): array|string|null
    {
        $count = count($tokens);
        for ($i = $index + $direction; $i >= 0 && $i < $count; $i += $direction) {
            $token = $tokens[$i];
            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            return $token;
        }
        return null;
    }
}
