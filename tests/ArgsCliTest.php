<?php

declare(strict_types=1);

namespace Kaly\Tests;

use PHPUnit\Framework\TestCase;

class ArgsCliTest extends TestCase
{
    /**
     * @param list<string> $args
     * @return array{int,string,string}
     */
    private function runCli(string $fixture, array $args = []): array
    {
        $process = proc_open([PHP_BINARY, __DIR__ . '/data/cli/' . $fixture, ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($process), $stdout, $stderr];
    }

    public function testAValidScriptWithoutArgumentsRunsAfterCli(): void
    {
        [$exit, $stdout, $stderr] = $this->runCli('args-cli-empty.php');

        $this->assertSame(0, $exit, $stderr);
        $this->assertSame("BOOTED\n", $stdout);
        $this->assertSame('', $stderr);
    }

    public function testHelpIsAutomaticAndDoesNotRunFollowingCode(): void
    {
        [$exit, $stdout, $stderr] = $this->runCli('args-cli-empty.php', ['--help']);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString("Create the database\n\nUsage:\n", $stdout);
        $this->assertStringContainsString('[--help]', $stdout);
        $this->assertStringContainsString('--help  Show this help', $stdout);
        $this->assertStringNotContainsString('BOOTED', $stdout);
        $this->assertSame('', $stderr);
    }

    public function testUnknownOptionIsAShortInputError(): void
    {
        [$exit, $stdout, $stderr] = $this->runCli('args-cli-empty.php', ['--nope']);

        $this->assertSame(2, $exit);
        $this->assertSame('', $stdout);
        $this->assertSame("Unknown option --nope\nRun with --help for usage.\n", $stderr);
    }

    public function testRepeatedOptionIsAnInputError(): void
    {
        [$exit, $stdout, $stderr] = $this->runCli('args-cli-import.php', ['--force', '--force']);

        $this->assertSame(2, $exit);
        $this->assertSame('', $stdout);
        $this->assertSame("Option --force is given more than once\nRun with --help for usage.\n", $stderr);
    }

    public function testMissingValueIsAnInputError(): void
    {
        [$exit, $stdout, $stderr] = $this->runCli('args-cli-import.php', ['--format']);

        $this->assertSame(2, $exit);
        $this->assertSame('', $stdout);
        $this->assertSame("Option --format requires a value\nRun with --help for usage.\n", $stderr);
    }

    public function testMissingRequiredArgumentIsAnInputError(): void
    {
        [$exit, $stdout, $stderr] = $this->runCli('args-cli-import.php', ['source.csv']);

        $this->assertSame(2, $exit);
        $this->assertSame('', $stdout);
        $this->assertSame("Missing required argument: destination\nRun with --help for usage.\n", $stderr);
    }

    public function testUnexpectedPositionalIsAnInputError(): void
    {
        [$exit, $stdout, $stderr] = $this->runCli('args-cli-empty.php', ['extra']);

        $this->assertSame(2, $exit);
        $this->assertSame('', $stdout);
        $this->assertSame("Unexpected positional argument: extra\nRun with --help for usage.\n", $stderr);
    }

    public function testHelpTakesPrecedenceOverUnknownInput(): void
    {
        [$exit, $stdout, $stderr] = $this->runCli('args-cli-empty.php', ['--help', '--unknown']);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Usage:', $stdout);
        $this->assertStringNotContainsString('BOOTED', $stdout);
        $this->assertSame('', $stderr);
    }

    public function testMalformedHelpDoesNotCountAsAHelpRequest(): void
    {
        [$exit, $stdout, $stderr] = $this->runCli('args-cli-empty.php', ['--help=1']);

        $this->assertSame(2, $exit);
        $this->assertSame('', $stdout);
        $this->assertSame("Option --help does not take a value\nRun with --help for usage.\n", $stderr);
    }

    public function testHelpAfterSeparatorIsALiteralPositional(): void
    {
        [$exit, $stdout, $stderr] = $this->runCli('args-cli-import.php', ['--', '--help', 'dest']);

        $this->assertSame(0, $exit, $stderr);
        $this->assertStringContainsString("BOOTED\n", $stdout);
        $this->assertStringContainsString("source=--help\n", $stdout);
        $this->assertStringContainsString("destination=dest\n", $stdout);
        $this->assertSame('', $stderr);
    }

    public function testInlineOptionValueLookingLikeHelpIsLiteral(): void
    {
        [$exit, $stdout, $stderr] = $this->runCli('args-cli-import.php', ['--format=--help', 'source.csv', 'dest']);

        $this->assertSame(0, $exit, $stderr);
        $this->assertStringContainsString("BOOTED\n", $stdout);
        $this->assertStringContainsString("format=--help\n", $stdout);
        $this->assertSame('', $stderr);
    }

    public function testSeparatedMissingValueBeforeHelpStillShowsHelp(): void
    {
        [$exit, $stdout, $stderr] = $this->runCli('args-cli-import.php', ['--format', '--help', 'source.csv', 'dest']);

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('Usage:', $stdout);
        $this->assertStringNotContainsString('BOOTED', $stdout);
        $this->assertSame('', $stderr);
    }

    public function testAValidCommandRunsWithNamedPositionals(): void
    {
        [$exit, $stdout, $stderr] = $this->runCli('args-cli-import.php', ['--force', '--format', 'json', 'source.csv', 'dest']);

        $this->assertSame(0, $exit, $stderr);
        $this->assertSame("BOOTED\nforce=yes\nformat=json\nsource=source.csv\ndestination=dest\n", $stdout);
        $this->assertSame('', $stderr);
    }

    public function testDeclarationErrorsAreNotCaughtAsInputErrors(): void
    {
        [$exit, $stdout, $stderr] = $this->runCli('args-cli-invalid-declaration.php');

        $this->assertSame(255, $exit);
        $this->assertStringContainsString('Kaly\\Ex', $stdout . $stderr);
        $this->assertStringNotContainsString('Run with --help for usage.', $stdout . $stderr);
    }
}
