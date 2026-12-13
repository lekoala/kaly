<?php

declare(strict_types=1);

namespace Kaly\Router;

use Kaly\Di\Reflection;
use Kaly\Ex;
use Kaly\Http\Input\RequestInput;
use Kaly\Util\Cast;
use ReflectionIntersectionType;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;
use ReflectionUnionType;

/**
 * What the framework reads on a controller action's signature.
 *
 * One home for the rules every route source must agree on — declared tables
 * and convention routing share them, so a method can never be routable one
 * way and refused the other.
 *
 * @internal Routing implementation detail, not an application extension point
 */
final class ActionSignature
{
    /**
     * The admissibility rule: an action is a public, non-static method.
     * Magic methods are never routable, except __invoke which IS the action.
     */
    public static function isAdmissible(ReflectionMethod $method): bool
    {
        $name = $method->getName();
        if (str_starts_with($name, '__') && $name !== RouterInterface::FALLBACK_ACTION) {
            return false;
        }
        return $method->isPublic() && !$method->isStatic();
    }

    /**
     * The RequestInput class a parameter asks for, or null when it is a
     * url-satisfied scalar.
     *
     * @return class-string<RequestInput>|null
     */
    public static function inputClassOf(ReflectionParameter $param): ?string
    {
        $name = Reflection::getParameterClassName($param);
        if ($name === null || !is_a($name, RequestInput::class, true)) {
            return null;
        }
        /** @var class-string<RequestInput> $name */
        return $name;
    }

    /**
     * The RequestInput class an action expects, if any. There is at most one
     * and it is always the last parameter — the dispatcher supplies it, the
     * url never reaches it.
     *
     * @param ReflectionParameter[] $actionParams
     * @return class-string<RequestInput>|null
     */
    public static function inputOf(array $actionParams, string $action, string $class): ?string
    {
        $last = count($actionParams) - 1;
        $inputClass = null;
        foreach ($actionParams as $i => $actionParam) {
            $name = self::inputClassOf($actionParam);
            if ($name === null) {
                continue;
            }
            if ($i !== $last) {
                throw new Ex(
                    RequestInput::class
                    . " parameter '{$actionParam->getName()}' must be the last parameter"
                    . " of action '{$action}' on '{$class}'",
                );
            }
            $inputClass = $name;
        }
        return $inputClass;
    }

    /**
     * Does this parameter expect an object? Such a parameter can never be
     * satisfied by a url segment.
     */
    public static function hasClassType(ReflectionParameter $param): bool
    {
        return Reflection::getParameterClassNames($param) !== [] || self::mentionsObjectType($param->getType());
    }

    /**
     * Reject an action parameter the url can never satisfy, after any trailing
     * RequestInput has been extracted by the route source.
     *
     * @internal Shared routing plumbing, not an application-facing assertion API
     */
    public static function assertRouteScalar(ReflectionParameter $param, string $action, string $class): void
    {
        if (!self::hasClassType($param)) {
            return;
        }
        $type = Reflection::getParameterClassName($param);
        if ($type === null) {
            throw new Ex(
                "Parameter '{$param->getName()}' of action '{$action}' on '{$class}' must be a route scalar"
                . ' or a trailing '
                . RequestInput::class,
            );
        }
        throw new Ex(
            'Move '
            . $type
            . ' $'
            . $param->getName()
            . ' to the constructor of '
            . $class
            . ' because '
            . $action
            . '() accepts only route scalars and a trailing '
            . RequestInput::class,
        );
    }

    /**
     * The builtin object type and intersections expect objects even when there
     * is no single class name to read from the declaration.
     */
    private static function mentionsObjectType(?ReflectionType $type): bool
    {
        if ($type instanceof ReflectionNamedType) {
            return $type->getName() === 'object';
        }
        if ($type instanceof ReflectionIntersectionType) {
            return true;
        }
        if ($type instanceof ReflectionUnionType) {
            foreach ($type->getTypes() as $member) {
                if (self::mentionsObjectType($member)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * An explicit route is a declaration: its action must be callable with
     * the placeholders, defaults and trailing input it declares.
     *
     * This is checked when the table compiles, so a signature that can never
     * be satisfied is a developer error instead of a silent 404.
     *
     * @param list<string> $placeholders
     * @param array<string,mixed> $defaults
     * @throws Ex
     */
    public static function assertSatisfiable(
        ReflectionMethod $method,
        string $route,
        array $placeholders,
        array $defaults,
        ?string $inputClass,
    ): void {
        $action = $method->getDeclaringClass()->getName() . '::' . $method->getName();
        $params = $method->getParameters();
        if ($inputClass !== null && $params !== []) {
            array_pop($params);
        }

        $names = [];
        foreach ($params as $param) {
            $name = $param->getName();
            if ($param->isVariadic()) {
                continue;
            }
            self::assertRouteScalar($param, $method->getName(), $method->getDeclaringClass()->getName());
            $names[] = $name;
            $satisfiedByRoute = in_array($name, $placeholders, true) || array_key_exists($name, $defaults);
            if (!$satisfiedByRoute && !$param->isOptional() && !$param->isDefaultValueAvailable()) {
                throw new Ex("Route '{$route}' has no placeholder or default for parameter '{$name}' of action '{$action}'");
            }
        }

        foreach ($placeholders as $placeholder) {
            if (!in_array($placeholder, $names, true)) {
                throw new Ex("Route '{$route}' declares placeholder '{$placeholder}' but action '{$action}' has no such parameter");
            }
        }
    }

    /**
     * Coerce a url segment to the builtin type a parameter asks for.
     *
     * Coercion is strict: an invalid value does not match the route and
     * raises a RouteNotFoundException (404) instead of flowing into the
     * action.
     *
     * @return int|float|bool|array<int,string>|string
     */
    public static function coerce(string $type, string $value): int|float|bool|array|string
    {
        return match ($type) {
            'int' => Cast::intOrNull($value) ?? throw new RouteNotFoundException("Invalid integer value '{$value}'"),
            'float' => Cast::floatOrNull($value) ?? throw new RouteNotFoundException("Invalid float value '{$value}'"),
            'bool' => Cast::boolOrNull($value) ?? throw new RouteNotFoundException("Invalid boolean value '{$value}'"),
            'array' => explode(',', $value),
            default => $value,
        };
    }
}
