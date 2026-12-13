<?php

declare(strict_types=1);

namespace Kaly\Core;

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
 *
 * This object builds paths but does not create them, except through the
 * explicitly named `ensureAll()`.
 */
final readonly class Paths
{
    public const MODULES = 'modules';
    public const PUBLIC = 'public';
    public const TEMP = 'temp';
    public const RESOURCES = 'resources';
    public const DATA = 'data';

    private string $base;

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

    /**
     * The directory containing the application modules.
     */
    public function modules(string ...$segments): string
    {
        return Fs::join($this->base, self::MODULES, ...$segments);
    }

    /**
     * The web document root exposed by the HTTP server.
     */
    public function public(string ...$segments): string
    {
        return Fs::join($this->base, self::PUBLIC, ...$segments);
    }

    /**
     * Non-public files provided by the application, such as translations.
     */
    public function resources(string ...$segments): string
    {
        return Fs::join($this->base, self::RESOURCES, ...$segments);
    }

    /**
     * Persistent data produced by the application, such as SQLite databases.
     */
    public function data(string ...$segments): string
    {
        return Fs::join($this->base, self::DATA, ...$segments);
    }

    /**
     * Browser-ready asset sources of the application, before publication.
     */
    public function assets(string ...$segments): string
    {
        return Fs::join($this->base, 'assets', ...$segments);
    }

    /**
     * Disposable runtime data such as caches and locks; create a subdirectory
     * with `Fs::ensureDir()` when a service requires it to exist.
     */
    public function temp(string ...$segments): string
    {
        return Fs::join($this->base, self::TEMP, ...$segments);
    }

    /**
     * Disposable runtime logs below the temp directory.
     */
    public function logs(string ...$segments): string
    {
        return Fs::join($this->base, self::TEMP, 'logs', ...$segments);
    }

    /**
     * Create the conventional directories, useful in development.
     * This is the deliberate filesystem operation of an otherwise pure path builder.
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
