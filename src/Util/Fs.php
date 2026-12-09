<?php

declare(strict_types=1);

namespace Kaly\Util;

use Kaly\Ex;

/**
 * Filesystem helpers used by bootstrap, modules and static file serving.
 *
 * Reference implementations: nette/utils FileSystem and Finder,
 * symfony/filesystem Filesystem.
 *
 * @link https://github.com/nette/utils/blob/master/src/Utils/FileSystem.php
 * @link https://github.com/nette/utils/blob/master/src/Utils/Finder.php
 * @link https://github.com/symfony/symfony/blob/7.1/src/Symfony/Component/Filesystem/Filesystem.php
 */
final class Fs
{
    /**
     * Read a whole file.
     *
     * @throws Ex When the file cannot be read
     */
    public static function getFile(string $filename): string
    {
        $contents = @file_get_contents($filename);
        if ($contents === false) {
            throw new Ex("Unable to read file: {$filename}");
        }
        return $contents;
    }

    /**
     * Write a file, creating its parent directory first.
     *
     * @throws Ex When the file cannot be written completely
     */
    public static function putFile(string $filename, string $data): void
    {
        $dir = dirname($filename);
        self::ensureDir($dir);
        $written = @file_put_contents($filename, $data);
        if ($written !== strlen($data)) {
            throw new Ex("Unable to write file: {$filename}");
        }
    }

    /**
     * Guess the mime type, defaulting to binary stream.
     */
    public static function contentType(string $filename): string
    {
        $res = @mime_content_type($filename);
        if ($res === false) {
            return 'application/octet-stream';
        }
        return $res;
    }

    /**
     * Join filesystem path segments lexically using DIRECTORY_SEPARATOR at boundaries.
     *
     * Empty segments are ignored, but "0" is preserved. Only the first non-empty
     * segment may be rooted or carry a Windows drive prefix. Unix, drive and UNC
     * roots and interior separators are preserved; trailing separators are removed.
     * No filesystem access or resolution of . / .. occurs: this is not a path
     * traversal security boundary.
     *
     * @throws Ex When a later segment is rooted or carries a drive prefix
     */
    public static function join(string ...$segments): string
    {
        $path = '';
        foreach ($segments as $segment) {
            if ($segment === '') {
                continue;
            }
            if ($path === '') {
                $path = self::dir($segment);
                continue;
            }
            if ($segment[0] === '/' || $segment[0] === '\\' || preg_match('/^[A-Za-z]:/', $segment)) {
                throw new Ex("Cannot join rooted or drive-prefixed path segment '{$segment}' after the first segment");
            }
            // A bare drive prefix is drive-relative: C: + file must stay C:file.
            $separator = preg_match('/^[A-Za-z]:$/D', $path) ? '' : DIRECTORY_SEPARATOR;
            $path = rtrim($path, '\\/') . $separator . self::dir($segment);
        }
        return $path;
    }

    /**
     * Remove trailing slashes or backslashes, preserving Unix, drive and UNC roots.
     * Interior separators are left untouched.
     */
    public static function dir(string $dir): string
    {
        $trimmed = rtrim($dir, '\\/');
        if ($dir !== '' && $trimmed === '') {
            return $dir[0];
        }
        if ($trimmed !== $dir && preg_match('/^[A-Za-z]:$/D', $trimmed)) {
            return $trimmed . $dir[2];
        }
        return $trimmed;
    }

    /**
     * The extension of a filename, without the dot (`index.php` gives `php`).
     *
     * The case is preserved: whether an extension is case-insensitive is a
     * policy decision, not a filesystem one.
     */
    public static function extension(string $filename): string
    {
        return pathinfo($filename, PATHINFO_EXTENSION);
    }

    /**
     * Create the directory recursively if needed, tolerating concurrent creation.
     * The mode defaults to 0o755 and is subject to umask; Windows ignores it.
     *
     * @throws Ex When the directory cannot be created
     */
    public static function ensureDir(string $dir, int $mode = 0o755): void
    {
        if (!is_dir($dir) && !@mkdir($dir, $mode, true) && !is_dir($dir)) {
            throw new Ex("Cannot create directory '{$dir}'");
        }
    }

    /**
     * Whether a relative path carries a segment that is empty (`a//b`),
     * `.`, `..`, or dot-prefixed (`.env`, `a/.git/x`): the segments never
     * valid in a published or served path.
     */
    public static function hasDotSegment(string $path): bool
    {
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_starts_with($segment, '.')) {
                return true;
            }
        }
        return false;
    }

    /**
     * Remove a directory and its contents without following symlinks or Windows junctions.
     * A missing directory is a no-op; an existing non-directory path and removal
     * failures throw.
     *
     * @throws Ex When the directory cannot be removed completely
     */
    public static function removeDir(string $dir): void
    {
        $dir = self::dir($dir);
        // PHP on Windows reports junctions with no file type in lstat(),
        // while is_link() can return false and pollute the stat cache.
        if (DIRECTORY_SEPARATOR === '\\') {
            $stat = @lstat($dir);
            if ($stat !== false && ($stat['mode'] & 0o170_000) === 0) {
                self::removeDirectory($dir);
                return;
            }
        }
        if (is_link($dir)) {
            // rmdir also handles dangling Windows directory symlinks.
            if (DIRECTORY_SEPARATOR === '\\' && @rmdir($dir)) {
                return;
            }
            self::removeFile($dir);
            return;
        }
        if (!is_dir($dir)) {
            if (file_exists($dir)) {
                throw new Ex("Cannot remove directory '{$dir}': path is not a directory");
            }
            return;
        }
        try {
            $entries = new \DirectoryIterator($dir);
        } catch (\UnexpectedValueException $e) {
            throw new Ex("Unable to open directory: {$dir}", 0, $e);
        }
        foreach ($entries as $entry) {
            if ($entry->isDot()) {
                continue;
            }
            $pathname = $entry->getPathname();
            if ($entry->isDir() || $entry->isLink() || DIRECTORY_SEPARATOR === '\\' && !$entry->isFile()) {
                self::removeDir($pathname);
            } else {
                self::removeFile($pathname);
            }
        }
        self::removeDirectory($dir);
    }

    /**
     * Strip the base directory and its separator from a path lexically.
     * Directory boundaries are respected; paths outside the base are unchanged.
     * Both separator styles are accepted, with case-sensitive comparison.
     */
    public static function relativePath(string $baseDir, string $path): string
    {
        $baseDir = self::dir($baseDir);
        if ($baseDir === '') {
            return $path;
        }
        $base = str_replace('\\', '/', $baseDir);
        $normalized = str_replace('\\', '/', $path);
        if ($normalized === $base) {
            return '';
        }
        $prefix = rtrim($base, '/') . '/';
        if (str_starts_with($normalized, $prefix)) {
            return substr($path, strlen($prefix));
        }
        return $path;
    }

    /**
     * Check that a path resolves inside the given directory.
     *
     * Both paths are resolved with realpath() first, so relative segments and
     * symlinks cannot escape the base directory. A directory boundary is
     * enforced so that "/var/www/public-other" is not considered inside
     * "/var/www/public".
     */
    public static function isInside(string $dir, string $path): bool
    {
        $realDir = realpath($dir);
        $realPath = realpath($path);
        if ($realDir === false || $realPath === false) {
            return false;
        }
        $realDir = rtrim($realDir, '/\\');
        return $realPath === $realDir || str_starts_with($realPath, $realDir . DIRECTORY_SEPARATOR);
    }

    /**
     * Find files matching a pattern, searching subdirectories recursively.
     *
     * @return array<string> Matching file paths
     */
    public static function glob(string $pattern, int $flags = 0): array
    {
        $files = glob($pattern, $flags);
        if (!$files) {
            $files = [];
        }
        $dirs = glob(dirname($pattern) . '/*', GLOB_ONLYDIR | GLOB_NOSORT);
        if (!$dirs) {
            $dirs = [];
        }
        foreach ($dirs as $dir) {
            $files = array_merge($files, self::glob($dir . '/' . basename($pattern), $flags));
        }
        return $files;
    }

    /**
     * @throws Ex When the file or link cannot be removed
     */
    private static function removeFile(string $filename): void
    {
        if (!@unlink($filename)) {
            throw new Ex("Unable to remove file: {$filename}");
        }
    }

    /**
     * @throws Ex When the directory cannot be removed
     */
    private static function removeDirectory(string $dir): void
    {
        if (!@rmdir($dir)) {
            throw new Ex("Unable to remove directory: {$dir}");
        }
    }
}
