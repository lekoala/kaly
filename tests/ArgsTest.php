<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Ex;
use Kaly\Util\Args;
use Kaly\Util\ArgsInputException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ArgsTest extends TestCase
{
    /**
     * @param list<string> $args
     * @param list<string>|array<string,string> $positionals
     */
    private static function parse(array $args, array $positionals = []): Args
    {
        return Args::parse(
            ['bin/import.php', ...$args],
            flags: ['dry-run', 'force'],
            values: ['format', 'output'],
            positionals: $positionals,
        );
    }

    public function testFlagFollowedByPositionalStaysAFlag(): void
    {
        $args = self::parse(['--dry-run', 'export.zip'], ['export' => 'Export archive']);

        $this->assertTrue($args->flag('dry-run'));
        $this->assertFalse($args->flag('force'));
        $this->assertSame('export.zip', $args->positional('export'));
        $this->assertSame('export.zip', $args->positional(0));
    }

    public function testValueSpellings(): void
    {
        $this->assertSame('html', self::parse(['--format=html'])->value('format'));
        $this->assertSame('html', self::parse(['--format', 'html'])->value('format'));
        $this->assertSame('a=b', self::parse(['--format=a=b'])->value('format'));
        $this->assertSame('', self::parse(['--format='])->value('format'));
        $this->assertSame('-1', self::parse(['--format=-1'])->value('format'));
        $this->assertSame('-', self::parse(['--output', '-'])->value('output'));
        $this->assertNull(self::parse([])->value('format'));
    }

    public function testOptionsBeforeAndAfterPositionals(): void
    {
        $args = self::parse(['a.zip', '--format', 'csv', 'b.zip', '--dry-run'], ['first' => 'First archive', 'second' => 'Second archive']);

        $this->assertSame(['a.zip', 'b.zip'], $args->positionals());
        $this->assertSame('a.zip', $args->positional('first'));
        $this->assertSame('b.zip', $args->positional('second'));
        $this->assertSame('csv', $args->value('format'));
        $this->assertTrue($args->flag('dry-run'));
    }

    public function testSeparatorEndsOptions(): void
    {
        $args = self::parse(['--dry-run', '--', '--force', '-x', 'file'], ['first', 'second', 'third']);

        $this->assertTrue($args->flag('dry-run'));
        $this->assertFalse($args->flag('force'));
        $this->assertSame(['--force', '-x', 'file'], $args->positionals());
    }

    public function testSingleDashIsPositional(): void
    {
        $args = self::parse(['-'], ['input']);

        $this->assertSame('-', $args->positional('input'));
    }

    public function testScriptNameIsNotAnArgument(): void
    {
        $this->assertSame([], Args::parse(['bin/import.php'])->positionals());
        $this->assertSame([], Args::parse([])->positionals());
    }

    /**
     * @return iterable<string,array{list<string>,string}>
     */
    public static function invalidArguments(): iterable
    {
        yield 'unknown option' => [['--verbose'], 'Unknown option --verbose'];
        yield 'unknown option with value' => [['--verbose=1'], 'Unknown option --verbose'];
        yield 'short option' => [['-n'], 'Unknown option -n'];
        yield 'flag with value' => [['--dry-run=1'], 'Option --dry-run does not take a value'];
        yield 'flag with empty value' => [['--dry-run='], 'Option --dry-run does not take a value'];
        yield 'missing value at end' => [['--format'], 'Option --format requires a value'];
        yield 'option instead of value' => [['--format', '--dry-run'], 'Option --format requires a value'];
        yield 'dash value needs equals' => [['--format', '-1'], 'Option --format requires a value'];
        yield 'repeated flag' => [['--force', '--force'], 'Option --force is given more than once'];
        yield 'repeated value' => [['--format=a', '--format', 'b'], 'Option --format is given more than once'];
    }

    /**
     * @param list<string> $args
     */
    #[DataProvider('invalidArguments')]
    public function testInvalidArgumentsThrowAnInputError(array $args, string $message): void
    {
        $this->expectException(ArgsInputException::class);
        $this->expectExceptionMessage($message);
        self::parse($args);
    }

    public function testMissingRequiredPositionalThrowsAnInputError(): void
    {
        $this->expectException(ArgsInputException::class);
        $this->expectExceptionMessage('Missing required argument: destination');
        Args::parse(['bin/import.php', 'source.csv'], positionals: [
            'source' => 'Source file',
            'destination' => 'Destination directory',
        ]);
    }

    public function testUnexpectedPositionalThrowsAnInputError(): void
    {
        $this->expectException(ArgsInputException::class);
        $this->expectExceptionMessage('Unexpected positional argument: extra');
        Args::parse(['bin/import.php', 'extra']);
    }

    public function testUnexpectedPositionalAfterSeparatorThrowsAnInputError(): void
    {
        $this->expectException(ArgsInputException::class);
        $this->expectExceptionMessage('Unexpected positional argument: --help');
        Args::parse(['bin/import.php', '--', '--help']);
    }

    public function testExtraPositionalBeyondDeclarationThrowsAnInputError(): void
    {
        $this->expectException(ArgsInputException::class);
        $this->expectExceptionMessage('Unexpected positional argument: extra');
        Args::parse(['bin/import.php', 'source.csv', 'extra'], positionals: ['source' => 'Source file']);
    }

    public function testHelpMustBeDeclaredForParse(): void
    {
        $this->expectException(ArgsInputException::class);
        $this->expectExceptionMessage('Unknown option --help');
        self::parse(['--help']);
    }

    public function testDescribedDeclarationsGenerateUsageAndSupportHelp(): void
    {
        $args = Args::parse(
            ['bin/import.php', '--help', 'export.zip'],
            flags: [
                'dry-run' => 'Show changes without writing them',
                'help' => 'Show this help',
            ],
            values: ['format' => 'Export format'],
            positionals: ['export' => 'Export archive'],
            description: 'Import an export archive',
        );

        $this->assertTrue($args->flag('help'));
        $this->assertSame(<<<'TXT'
            Import an export archive

            Usage:
              bin/import.php [--dry-run] [--help] [--format <format>] <export>

            Options:
              --dry-run          Show changes without writing them
              --help             Show this help
              --format <format>  Export format

            Arguments:
              export  Export archive

            TXT, $args->usage());
    }

    public function testExplicitHelpIsAddedToUsage(): void
    {
        $args = Args::parse(['bin/import.php'], flags: ['help'], description: 'Create the database');

        $this->assertSame(<<<'TXT'
            Create the database

            Usage:
              bin/import.php [--help]

            Options:
              --help  Show this help

            TXT, $args->usage());
    }

    public function testCustomHelpDescriptionIsPreserved(): void
    {
        $args = Args::parse(['bin/import.php'], flags: ['help' => 'Display command usage']);

        $this->assertStringContainsString('--help  Display command usage', $args->usage());
    }

    public function testHelpCannotBeDeclaredAsAValueOption(): void
    {
        $this->expectException(Ex::class);
        $this->expectExceptionMessage('Option --help is reserved for the help convention');
        Args::parse(['bin/import.php'], values: ['help' => 'Help topic']);
    }

    public function testHelpCanBeDeclaredAsAPositional(): void
    {
        $args = Args::parse(['bin/import.php', 'install'], positionals: ['help' => 'Help topic']);

        $this->assertSame('install', $args->positional('help'));
        $this->assertStringContainsString('<help>', $args->usage());
    }

    public function testNumericPositionalNamesGenerateUsage(): void
    {
        $args = Args::parse(['bin/import.php', 'year'], positionals: ['2026']);

        $this->assertSame('year', $args->positional('2026'));
        $this->assertStringContainsString('<2026>', $args->usage());
        $this->assertStringContainsString('  2026', $args->usage());
    }

    public function testInvalidPositionalNameIsAProgrammingError(): void
    {
        $this->expectException(Ex::class);
        Args::parse([], positionals: ['input file']);
    }

    public function testUndeclaredPositionalNameIsAProgrammingError(): void
    {
        $args = Args::parse(['bin/import.php', 'source.csv'], positionals: ['source']);

        try {
            $args->positional('destination');
            $this->fail('Reading an undeclared positional should throw');
        } catch (Ex $e) {
            $this->assertNotInstanceOf(ArgsInputException::class, $e);
            $this->assertSame('Positional argument destination is not declared', $e->getMessage());
        }
    }

    public function testUndeclaredPositionalIndexIsAProgrammingError(): void
    {
        $args = Args::parse(['bin/import.php', 'source.csv'], positionals: ['source']);

        $this->expectException(Ex::class);
        $this->expectExceptionMessage('Positional argument 1 is not declared');
        $args->positional(1);
    }

    public function testUndeclaredFlagIsAProgrammingError(): void
    {
        $this->expectException(Ex::class);
        self::parse([])->flag('format');
    }

    public function testUndeclaredValueIsAProgrammingError(): void
    {
        $this->expectException(Ex::class);
        self::parse([])->value('dry-run');
    }

    public function testOptionDeclaredTwiceIsAProgrammingError(): void
    {
        $this->expectException(Ex::class);
        $this->expectExceptionMessage('Option --format is declared more than once');
        Args::parse([], flags: ['format'], values: ['format']);
    }

    public function testInvalidOptionNameIsAProgrammingError(): void
    {
        $this->expectException(Ex::class);
        Args::parse([], flags: ['--dry-run']);
    }

    public function testInputErrorsUseADistinctExceptionType(): void
    {
        try {
            self::parse(['--verbose']);
            $this->fail('Unknown input should throw');
        } catch (ArgsInputException $e) {
            $this->assertInstanceOf(Ex::class, $e);
            $this->assertSame('Unknown option --verbose', $e->getMessage());
        }
    }

    public function testParseRejectsMalformedInputEvenWhenHelpIsPresent(): void
    {
        $this->expectException(ArgsInputException::class);
        $this->expectExceptionMessage('Option --format requires a value');
        self::parse(['--format', '--help']);
    }
}
