<?php

declare(strict_types=1);

namespace Kaly\Tests\Support;

/**
 * Records which module routes files were loaded, in order.
 */
final class RoutesAutoloadProbe
{
    /**
     * @var list<string>
     */
    public static array $loaded = [];

    public static function record(string $module): void
    {
        self::$loaded[] = $module;
    }

    public static function reset(): void
    {
        self::$loaded = [];
    }
}
