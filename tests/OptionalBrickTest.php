<?php

declare(strict_types=1);

namespace Kaly\Tests;

use PHPUnit\Framework\TestCase;

/**
 * brick/date-time is optional: referencing its types in an input must not
 * break the mapper when the package is absent.
 */
final class OptionalBrickTest extends TestCase
{
    public function testTheMapperStillRejectsAnUnavailableCivilType(): void
    {
        $autoload = var_export(dirname(__DIR__) . '/vendor/autoload.php', true);
        $code =
            '$loader = require '
            . $autoload
            . '; '
            . 'spl_autoload_unregister([$loader, "loadClass"]); '
            . 'spl_autoload_register(static function (string $class) use ($loader): void { '
            . 'if (str_starts_with($class, "Brick\\\\DateTime\\\\")) { return; } '
            . '$loader->loadClass($class); }); '
            . 'if (class_exists("Brick\\\\DateTime\\\\LocalDate")) { echo "HAS_BRICK"; return; } '
            . '$input = new class implements \Kaly\Http\Input\RequestInput { '
            . 'public function __construct(public ?\Brick\DateTime\LocalDate $date = null) {} }; '
            . '$request = (new \Nyholm\Psr7\ServerRequest("GET", "/"))->withQueryParams(["date" => "2026-11-28"]); '
            . 'try { (new \Kaly\Http\Input\InputMapper())->map($request, get_class($input)); echo "MAPPED"; } '
            . 'catch (\LogicException $e) { '
            . 'echo str_contains($e->getMessage(), "unsupported type") ? "UNSUPPORTED" : "OTHER"; }';

        $pipes = [];
        $process = proc_open([PHP_BINARY, '-n', '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        if (!is_resource($process)) {
            $this->markTestSkipped('Unable to start a PHP subprocess.');
        }

        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        $this->assertSame(0, $exit, 'Optional dependency subprocess failed: ' . $stderr);
        $this->assertSame('UNSUPPORTED', $stdout);
    }
}
