<?php

declare(strict_types=1);

namespace Kaly\Asset;

use Kaly\Ex;
use Kaly\Util\Fs;

/**
 * The known asset roots, by namespace: `app` for the application, one entry
 * per module that has an `assets/` directory.
 *
 * ```text
 * app   -> /project/assets
 * admin -> /project/modules/Admin/assets
 * ```
 *
 * Shared by Assets (URL generation), AssetPublisher (build) and AssetServer
 * (development) so the namespace mapping lives in exactly one place.
 */
final class AssetSources
{
    /**
     * @param array<string,string> $sources Namespace => absolute directory
     */
    public function __construct(
        private array $sources = [],
    ) {
        $normalized = [];
        foreach ($this->sources as $namespace => $dir) {
            $normalized = self::add($normalized, (string) $namespace, $dir);
        }
        $this->sources = $normalized;
    }

    /**
     * Return a copy with one added source. Registering the same normalized
     * directory again is idempotent; a different directory is a configuration
     * error because no package may silently replace another source.
     */
    public function with(string $namespace, string $dir): self
    {
        $sources = self::add($this->sources, $namespace, $dir);
        if ($sources === $this->sources) {
            return $this;
        }
        return new self($sources);
    }

    /**
     * @return array<string,string> Namespace => absolute directory
     */
    public function all(): array
    {
        return $this->sources;
    }

    public function has(string $namespace): bool
    {
        return array_key_exists($namespace, $this->sources);
    }

    /**
     * The absolute source directory of a namespace.
     *
     * @throws Ex When the namespace is unknown
     */
    public function get(string $namespace): string
    {
        if (!array_key_exists($namespace, $this->sources)) {
            throw new Ex("Unknown asset namespace '@{$namespace}'");
        }
        return $this->sources[$namespace];
    }

    /**
     * @param array<string,string> $sources
     * @return array<string,string>
     */
    private static function add(array $sources, string $namespace, string $dir): array
    {
        $namespace = trim($namespace);
        if ($namespace === '' || !preg_match('/^[a-z0-9][a-z0-9-]*$/D', $namespace)) {
            throw new Ex("Invalid asset namespace '{$namespace}'");
        }
        $dir = Fs::dir($dir);
        if (array_key_exists($namespace, $sources)) {
            if (self::isSameDirectory($sources[$namespace], $dir)) {
                return $sources;
            }
            throw new Ex("Asset namespace '@{$namespace}' is already registered with a different directory");
        }
        $sources[$namespace] = $dir;
        return $sources;
    }

    /**
     * Compare two normalized directories lexically. Both separators are
     * equivalent on Windows; elsewhere a backslash is part of a filename.
     */
    private static function isSameDirectory(string $a, string $b): bool
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $a = str_replace('\\', '/', $a);
            $b = str_replace('\\', '/', $b);
        }
        return $a === $b;
    }
}
