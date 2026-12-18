<?php

declare(strict_types=1);

namespace Kaly\Router;

/**
 * Presentation of the routing declaration for diagnostics.
 *
 * This collaborator is deliberately separate from matching: it only formats
 * state the router already owns, and it is never used on the request path.
 *
 * @internal Router plumbing, not an application extension point
 *
 * @phpstan-type DescribedRoute array{path:string,locale:?string,methods:list<string>,name:?string,controller:class-string,action:string,priority:int,middlewares:list<class-string>}
 * @phpstan-type DescribedTableResolver array{type:'table',class:string,routes:list<DescribedRoute>}
 * @phpstan-type DescribedPassiveResolver array{type:'convention'|'custom',class:string}
 * @phpstan-type DescribedResolver DescribedTableResolver|DescribedPassiveResolver
 * @phpstan-type DescribedModule array{namespace:string,mount:array<string,string>,localized:bool,middlewares:list<class-string>,resolvers:list<DescribedResolver>}
 * @phpstan-type DescribedClaim array{module:string,prefix:string,locale:?string,routes:list<DescribedRoute>}
 * @phpstan-type RouterDescriptionData array{defaultModule:?string,locales:list<string>,localePrefixes:bool,trailingSlash:string,modules:array<string,DescribedModule>,claims:list<DescribedClaim>}
 */
final class RouterInspector
{
    /**
     * @param array<string,RouteScope> $modules
     * @param array<string,list<ResolverInterface|class-string<ResolverInterface>>> $resolvers
     * @param list<array{id:string,locale:?string,segments:list<string>,table:TableResolver}> $claims
     * @param list<string> $locales
     * @return RouterDescriptionData
     */
    public static function describe(
        array $modules,
        array $resolvers,
        array $claims,
        ?string $default,
        array $locales,
        bool $localePrefixes,
        TrailingSlash $trailingSlash,
    ): array {
        $describedModules = [];
        foreach ($modules as $id => $module) {
            $describedResolvers = [];
            foreach ($resolvers[$id] as $resolver) {
                $describedResolvers[] = self::describeResolver($resolver);
            }
            $describedModules[$id] = [
                'namespace' => $module->getNamespace(),
                'mount' => $module->getMount(),
                'localized' => $module->isLocalized(),
                'middlewares' => $module->middlewares(),
                'resolvers' => $describedResolvers,
            ];
        }

        $describedClaims = [];
        foreach ($claims as $claim) {
            $routes = $claim['table']->collection()->toArray();
            // Under a localized prefix, matching only reaches the entries of
            // its locale (and the locale-independent ones): report the routes
            // that are actually accessible there.
            if ($localePrefixes && $claim['locale'] !== null) {
                $routes = array_values(array_filter(
                    $routes,
                    static fn(array $route): bool => $route['locale'] === null || $route['locale'] === $claim['locale'],
                ));
            }
            $describedClaims[] = [
                'module' => $claim['id'],
                'prefix' => '/' . implode('/', $claim['segments']),
                'locale' => $claim['locale'],
                'routes' => $routes,
            ];
        }

        return [
            'defaultModule' => $default,
            'locales' => $locales,
            'localePrefixes' => $localePrefixes,
            'trailingSlash' => strtolower($trailingSlash->name),
            'modules' => $describedModules,
            'claims' => $describedClaims,
        ];
    }

    /**
     * @param ResolverInterface|class-string<ResolverInterface> $resolver
     * @return DescribedResolver
     */
    private static function describeResolver(ResolverInterface|string $resolver): array
    {
        if ($resolver instanceof TableResolver) {
            return [
                'type' => 'table',
                'class' => TableResolver::class,
                'routes' => $resolver->collection()->toArray(),
            ];
        }

        $isConvention = $resolver instanceof ConventionResolver || $resolver === ConventionResolver::class;
        return [
            'type' => $isConvention ? 'convention' : 'custom',
            'class' => is_string($resolver) ? $resolver : self::stableClassName($resolver),
        ];
    }

    /**
     * Anonymous class names contain a null byte and an opaque suffix. Their
     * file and line are a stable diagnostic identity instead.
     */
    private static function stableClassName(ResolverInterface $resolver): string
    {
        $class = $resolver::class;
        $marker = '@anonymous';
        $position = strpos($class, $marker);
        if ($position === false) {
            return $class;
        }
        $location = substr($class, $position + strlen($marker));
        $location = ltrim($location, "\0");
        $location = preg_replace('/\$[^$]*$/', '', $location) ?? $location;
        return "anonymous class ({$location})";
    }
}
