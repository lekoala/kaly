<?php

declare(strict_types=1);

namespace Kaly\Asset;

use Kaly\Ex;
use Kaly\Http\PublicFilePolicy;
use Kaly\Util\Env;
use Kaly\Util\Fs;

/**
 * Publishes browser-ready asset sources to an immutable versioned directory:
 *
 * ```text
 * assets/*               -> public/assets/<version>/app/*
 * modules/Admin/assets/* -> public/assets/<version>/admin/*
 * ```
 *
 * Publishing is a build step owned by the application (eg: `bin/build.php`,
 * an optional task runner or CI), never a runtime operation and never a
 * framework CLI:
 *
 * ```php
 * $publisher = new AssetPublisher($sources, $paths->public());
 * $publisher->publish();
 * ```
 *
 * Rules: symlinks fail loudly, dot segments (`.env`, `.git/`, ...) are never
 * published, executable extensions are refused. An existing destination is
 * considered already published and left untouched: a given version is
 * immutable.
 */
final class AssetPublisher
{
    public function __construct(
        private AssetSources $sources,
        private string $publicDir,
        private ?string $version = null,
    ) {
        $this->publicDir = Fs::dir($publicDir);
    }

    /**
     * Publish every source and write `public/assets/.version` atomically.
     * Returns the effective version.
     *
     * @throws Ex On symlinks or unreadable sources
     */
    public function publish(?string $version = null): string
    {
        $resolved = $version ?? $this->version;
        if ($resolved !== null) {
            $resolved = trim($resolved);
        }
        if ($resolved === null || $resolved === '') {
            if (Env::has(Assets::ENV_VERSION)) {
                $resolved = trim(Env::getString(Assets::ENV_VERSION));
            }
        }
        if ($resolved === null || $resolved === '') {
            $resolved = $this->contentHash();
        }
        self::assertValidVersion($resolved);

        $dest = Fs::join($this->publicDir, 'assets', $resolved);
        if (is_dir($dest)) {
            $this->writeVersionFile($resolved);
            return $resolved;
        }

        // Build the version aside, then rename it into place: a failed publish
        // never leaves a partial version that a retry would trust as complete
        $assetsDir = Fs::join($this->publicDir, 'assets');
        Fs::ensureDir($assetsDir);
        $pending = Fs::join($assetsDir, '.pending-' . $resolved . '-' . getmypid() . '-' . bin2hex(random_bytes(4)));
        Fs::ensureDir($pending);
        try {
            foreach ($this->sources->all() as $namespace => $dir) {
                // PHP casts numeric-string array keys to integers
                $namespace = (string) $namespace;
                $this->publishNamespace($namespace, $dir, $pending);
            }
            if (!@rename($pending, $dest)) {
                if (!is_dir($dest)) {
                    throw new Ex("Could not publish assets to '{$dest}'");
                }
                // Another build published the same immutable version first
                Fs::removeDir($pending);
            }
        } catch (\Throwable $e) {
            Fs::removeDir($pending);
            throw $e;
        }

        $this->writeVersionFile($resolved);

        return $resolved;
    }

    /**
     * Remove old published versions, keeping the $keep most recent
     * directories. The version named by `.version` is always kept too,
     * even when it falls outside that window: a rolled-back app keeps
     * serving its assets. Call this from the build script after publish().
     *
     * @return int The number of removed versions
     */
    public function prune(int $keep = 3): int
    {
        $assetsDir = Fs::join($this->publicDir, 'assets');
        if (!is_dir($assetsDir)) {
            return 0;
        }

        $versionFile = Fs::join($assetsDir, Assets::VERSION_FILE);
        $active = is_file($versionFile) ? trim(Fs::getFile($versionFile)) : '';

        $versions = [];
        foreach (glob(Fs::join($assetsDir, '*'), GLOB_ONLYDIR) ?: [] as $dir) {
            $version = basename($dir);
            if (!str_starts_with($version, '.')) {
                $versions[$version] = (int) filemtime($dir);
            }
        }
        arsort($versions);

        $removed = 0;
        $position = 0;
        foreach (array_keys($versions) as $version) {
            $position++;
            // PHP turns a numeric directory name into an integer key: compare
            // the string form, or a rolled-back build such as '101' is removed
            if ($position <= $keep || (string) $version === $active) {
                continue;
            }
            Fs::removeDir(Fs::join($assetsDir, (string) $version));
            $removed++;
        }
        return $removed;
    }

    /**
     * Deterministic content hash over sorted relative paths and file
     * contents (SHA-256, truncated to 10 chars).
     */
    public function contentHash(): string
    {
        $ctx = hash_init('sha256');
        $sources = $this->sources->all();
        ksort($sources);
        foreach ($sources as $namespace => $dir) {
            // PHP casts numeric-string array keys to integers
            $namespace = (string) $namespace;
            foreach ($this->collect($namespace, $dir) as $relative => $file) {
                hash_update($ctx, $namespace . "\0" . $relative . "\0");
                hash_update_file($ctx, $file);
            }
        }
        return substr(hash_final($ctx), 0, 10);
    }

    /**
     * @throws Ex
     */
    public static function assertValidVersion(string $version): void
    {
        if ($version === '' || $version === '.' || $version === '..' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $version)) {
            throw new Ex("Invalid asset version '{$version}'");
        }
    }

    private function publishNamespace(string $namespace, string $dir, string $dest): void
    {
        foreach ($this->collect($namespace, $dir) as $relative => $file) {
            $target = Fs::join($dest, $namespace, str_replace('/', DIRECTORY_SEPARATOR, $relative));
            Fs::ensureDir(dirname($target));
            if (!copy($file, $target)) {
                throw new Ex("Could not publish '{$file}'");
            }
        }
    }

    /**
     * List publishable files of one namespace: relative path => absolute file.
     * Dot segments are skipped, symlinks fail, forbidden extensions are refused.
     *
     * @return array<string,string>
     *
     * @throws Ex
     */
    private function collect(string $namespace, string $dir): array
    {
        $files = [];
        if (!is_dir($dir)) {
            return $files;
        }
        if (is_link($dir)) {
            throw new Ex("Asset source '@{$namespace}' is a symlink: '{$dir}'");
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_PATHNAME),
            \RecursiveIteratorIterator::LEAVES_ONLY,
        );
        /** @var string $pathname */
        foreach ($iterator as $pathname) {
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', Fs::relativePath($dir, $pathname));
            // Dot segments are skipped rather than fatal: a `.git/` inside a
            // source dir must not fail the publish
            if (Fs::hasDotSegment($relative)) {
                continue;
            }
            if (is_link($pathname)) {
                throw new Ex("Asset symlink is not supported: '{$pathname}'");
            }
            if (!is_file($pathname)) {
                continue;
            }
            $extension = Fs::extension($pathname);
            if (PublicFilePolicy::isForbiddenExtension($extension)) {
                throw new Ex("Asset extension '.{$extension}' is not publishable: '{$pathname}'");
            }
            $files[$relative] = $pathname;
        }
        ksort($files);

        return $files;
    }

    private function writeVersionFile(string $version): void
    {
        $dir = Fs::join($this->publicDir, 'assets');
        Fs::ensureDir($dir);
        $tmp = Fs::join($dir, '.' . Assets::VERSION_FILE . '.' . getmypid() . '.tmp');
        Fs::putFile($tmp, $version . "\n");
        // Atomic on the same filesystem; fallback to copy on Windows quirks
        if (!@rename($tmp, Fs::join($dir, Assets::VERSION_FILE))) {
            try {
                Fs::putFile(Fs::join($dir, Assets::VERSION_FILE), $version . "\n");
            } finally {
                @unlink($tmp);
            }
        }
    }
}
