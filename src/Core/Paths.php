<?php

declare(strict_types=1);

namespace Kaly\Core;

use Kaly\Di\Reflection;
use Kaly\Util\Fs;

/**
 * The conventional directories of an application
 *
 * ```text
 * base/
 *   modules/     one folder per module
 *   public/      the document root
 *   resources/   shared, non public files provided by the application
 *   data/        persistent data produced by the application
 *   temp/        caches and other disposable runtime files
 *     logs/      disposable runtime logs
 * ```
 */
final readonly class Paths
{
    public const MODULES = 'modules';
    public const PUBLIC = 'public';
    public const TEMP = 'temp';
    public const RESOURCES = 'resources';
    public const DATA = 'data';

    public string $base;

    public function __construct(string $base)
    {
        $this->base = Fs::dir($base);
    }

    /**
     * The application base directory, or a file below it when segments are given.
     */
    public function base(string ...$segments): string
    {
        return Fs::join($this->base, ...$segments);
    }

    public function modules(string ...$segments): string
    {
        return Fs::join($this->base, self::MODULES, ...$segments);
    }

    public function public(string ...$segments): string
    {
        return Fs::join($this->base, self::PUBLIC, ...$segments);
    }

    public function resources(string ...$segments): string
    {
        return Fs::join($this->base, self::RESOURCES, ...$segments);
    }

    /**
     * Persistent data produced by the application
     */
    public function data(string ...$segments): string
    {
        return Fs::join($this->base, self::DATA, ...$segments);
    }

    public function assets(string ...$segments): string
    {
        return Fs::join($this->base, 'assets', ...$segments);
    }

    public function temp(string ...$segments): string
    {
        return Fs::join($this->base, self::TEMP, ...$segments);
    }

    /**
     * The disposable runtime logs folder
     */
    public function logs(string ...$segments): string
    {
        return Fs::join($this->base, self::TEMP, 'logs', ...$segments);
    }

    /**
     * A dedicated temp folder, created if needed
     */
    public function tempFor(string|object $name): string
    {
        $dir = Fs::join($this->temp(), strtolower(Reflection::getShortClassName($name)));
        Fs::ensureDir($dir);
        return $dir;
    }

    /**
     * Create the conventional directories (useful in development)
     */
    public function ensureAll(): void
    {
        Fs::ensureDir($this->public());
        Fs::ensureDir($this->resources());
        Fs::ensureDir($this->data());
        Fs::ensureDir($this->modules());
        Fs::ensureDir($this->temp());
    }
}
