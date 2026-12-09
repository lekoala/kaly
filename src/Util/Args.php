<?php

declare(strict_types=1);

namespace Kaly\Util;

use Kaly\Ex;

/**
 * Command line arguments of a `bin/*.php` script, parsed against declared options.
 *
 * Declaring which long options are flags and which take a value removes the
 * ambiguity of `--dry-run export.zip`. Supported: `--flag`, `--name=value`,
 * `--name value`, the `--` separator, options before or after positionals.
 * Positionals are declared by name, required exactly as declared, and readable
 * by name or index. Invalid input throws `ArgsInputException`; invalid
 * declarations and undeclared accessor names are programming errors and throw
 * `Kaly\Ex`. Short options, negation, repeated values, typed values and
 * subcommands remain out of scope; use symfony/console for them.
 */
final class Args
{
    private const HELP = 'help';

    /**
     * @param array<string,bool> $flags
     * @param array<string,?string> $values
     * @param list<string> $positionals
     * @param array<string,string> $flagDescriptions
     * @param array<string,string> $valueDescriptions
     * @param array<string,string> $positionalDescriptions
     */
    private function __construct(
        private readonly array $flags,
        private readonly array $values,
        private readonly array $positionals,
        private readonly array $flagDescriptions,
        private readonly array $valueDescriptions,
        private readonly array $positionalDescriptions,
        private readonly string $description,
        private readonly string $script,
    ) {}

    /**
     * Flags, values and positionals accept a list of names or a map of
     * name => description. Declare `help` explicitly when a parse-only script
     * handles it; `cli()` adds it automatically. Declared positionals are
     * required and extra positionals are rejected.
     *
     * `parse()` never writes output and never exits.
     *
     * @param list<string> $argv Arguments as PHP provides them, starting with the script
     * @param list<string>|array<string,string> $flags Options without a value
     * @param list<string>|array<string,string> $values Options requiring a value
     * @param list<string>|array<string,string> $positionals Required positional argument descriptions
     * @param string $description Script description shown before usage
     * @throws ArgsInputException When the arguments do not match the declared options
     * @throws Ex When a declaration is invalid
     */
    public static function parse(
        array $argv,
        array $flags = [],
        array $values = [],
        array $positionals = [],
        string $description = '',
    ): self {
        [$args, $inputError] = self::parseInput($argv, $flags, $values, $positionals, $description, false);
        if ($inputError !== null) {
            throw $inputError;
        }
        return $args;
    }

    /**
     * The conventional boundary of a `bin/*.php` script.
     *
     * Input errors are written to STDERR and exit with status 2. A valid
     * `--help` option writes the generated usage to STDOUT and exits with
     * status 0 before application boot code. Programming errors are not caught.
     *
     * @param list<string> $argv Arguments as PHP provides them, starting with the script
     * @param list<string>|array<string,string> $flags Options without a value
     * @param list<string>|array<string,string> $values Options requiring a value
     * @param list<string>|array<string,string> $positionals Required positional argument descriptions
     * @param string $description Script description shown before usage
     * @throws Ex When a declaration is invalid
     */
    public static function cli(array $argv, array $flags = [], array $values = [], array $positionals = [], string $description = ''): self
    {
        [$args, $inputError] = self::parseInput($argv, $flags, $values, $positionals, $description, true);

        if ($args->flag(self::HELP)) {
            fwrite(STDOUT, $args->usage());
            exit(0);
        }
        if ($inputError !== null) {
            fwrite(STDERR, $inputError->getMessage() . PHP_EOL . 'Run with --help for usage.' . PHP_EOL);
            exit(2);
        }
        return $args;
    }

    /**
     * @param list<string> $argv
     * @param list<string>|array<string,string> $flags
     * @param list<string>|array<string,string> $values
     * @param list<string>|array<string,string> $positionals
     * @return array{self,?ArgsInputException}
     */
    private static function parseInput(
        array $argv,
        array $flags,
        array $values,
        array $positionals,
        string $description,
        bool $includeHelp,
    ): array {
        [$flagDescriptions, $valueDescriptions, $positionalDescriptions] = self::declarationDescriptions(
            $flags,
            $values,
            $positionals,
            $includeHelp,
        );

        $declaredFlags = self::declare(array_keys($flagDescriptions), [], false);
        $declaredValues = self::declare(array_keys($valueDescriptions), $declaredFlags, null);
        [$declaredFlags, $declaredValues, $positionalsParsed, $inputError] = self::scanInput(
            array_slice($argv, 1),
            $declaredFlags,
            $declaredValues,
        );

        $positionalNames = array_keys($positionalDescriptions);
        $expectedPositionals = count($positionalNames);
        $actualPositionals = count($positionalsParsed);
        if ($actualPositionals < $expectedPositionals) {
            $inputError = self::inputError($inputError, 'Missing required argument: ' . $positionalNames[$actualPositionals]);
        } elseif ($actualPositionals > $expectedPositionals) {
            $inputError = self::inputError($inputError, 'Unexpected positional argument: ' . $positionalsParsed[$expectedPositionals]);
        }

        $parsed = new self(
            $declaredFlags,
            $declaredValues,
            $positionalsParsed,
            $flagDescriptions,
            $valueDescriptions,
            $positionalDescriptions,
            $description,
            is_string($argv[0] ?? null) && $argv[0] !== '' ? $argv[0] : 'script.php',
        );
        return [$parsed, $inputError];
    }

    /**
     * Scan every token so `cli()` can give a valid help option precedence over
     * unrelated input errors. The first error remains the reported one.
     *
     * @param list<string> $args
     * @param array<string,bool> $declaredFlags
     * @param array<string,?string> $declaredValues
     * @return array{array<string,bool>,array<string,?string>,list<string>,?ArgsInputException}
     */
    private static function scanInput(array $args, array $declaredFlags, array $declaredValues): array
    {
        $positionalsParsed = [];
        $seen = [];
        $inputError = null;
        $count = count($args);
        for ($i = 0; $i < $count; $i++) {
            $arg = $args[$i];
            if ($arg === '--') {
                array_push($positionalsParsed, ...array_slice($args, $i + 1));
                break;
            }
            if ($arg === '-' || !str_starts_with($arg, '-')) {
                $positionalsParsed[] = $arg;
                continue;
            }
            if (!str_starts_with($arg, '--')) {
                $inputError = self::inputError($inputError, "Unknown option {$arg}");
                continue;
            }

            $name = substr($arg, 2);
            $inline = null;
            $equals = strpos($name, '=');
            if ($equals !== false) {
                $inline = substr($name, $equals + 1);
                $name = substr($name, 0, $equals);
            }
            if (isset($seen[$name])) {
                $inputError = self::inputError($inputError, "Option --{$name} is given more than once");
            }
            $seen[$name] = true;

            if (array_key_exists($name, $declaredFlags)) {
                if ($inline !== null) {
                    $inputError = self::inputError($inputError, "Option --{$name} does not take a value");
                } else {
                    $declaredFlags[$name] = true;
                }
                continue;
            }
            if (!array_key_exists($name, $declaredValues)) {
                $inputError = self::inputError($inputError, "Unknown option --{$name}");
                continue;
            }

            if ($inline === null) {
                $next = $args[$i + 1] ?? null;
                if ($next === null || $next !== '-' && str_starts_with($next, '-')) {
                    $inputError = self::inputError($inputError, "Option --{$name} requires a value");
                } else {
                    $inline = $next;
                    $i++;
                }
            }
            if ($inline !== null) {
                $declaredValues[$name] = $inline;
            }
        }
        return [$declaredFlags, $declaredValues, $positionalsParsed, $inputError];
    }

    private static function inputError(?ArgsInputException $current, string $message): ArgsInputException
    {
        return $current ?? new ArgsInputException($message);
    }

    /**
     * Whether a declared flag is present
     */
    public function flag(string $name): bool
    {
        if (!array_key_exists($name, $this->flags)) {
            throw new Ex("Flag --{$name} is not declared");
        }
        return $this->flags[$name];
    }

    /**
     * The value of a declared option, or null when it is absent
     */
    public function value(string $name): ?string
    {
        if (!array_key_exists($name, $this->values)) {
            throw new Ex("Option --{$name} is not declared");
        }
        return $this->values[$name];
    }

    /**
     * A declared positional argument, by name or by zero-based index
     */
    public function positional(string|int $nameOrIndex): string
    {
        $names = array_keys($this->positionalDescriptions);
        if (is_string($nameOrIndex)) {
            $index = false;
            foreach ($names as $position => $name) {
                if ((string) $name === $nameOrIndex) {
                    $index = $position;
                    break;
                }
            }
            if ($index === false) {
                throw new Ex("Positional argument {$nameOrIndex} is not declared");
            }
        } else {
            $index = $nameOrIndex;
            if ($index < 0 || $index >= count($names)) {
                throw new Ex("Positional argument {$index} is not declared");
            }
        }
        return $this->positionals[$index];
    }

    /**
     * @return list<string>
     */
    public function positionals(): array
    {
        return $this->positionals;
    }

    /**
     * Generate usage from the same declarations used for parsing. The script
     * decides where and when to write it.
     */
    public function usage(): string
    {
        $parts = [];
        foreach (array_keys($this->flagDescriptions) as $name) {
            $parts[] = '[--' . $name . ']';
        }
        foreach (array_keys($this->valueDescriptions) as $name) {
            $parts[] = '[--' . $name . ' <' . $name . '>]';
        }
        foreach (array_keys($this->positionalDescriptions) as $name) {
            $parts[] = '<' . $name . '>';
        }

        $lines = [];
        if ($this->description !== '') {
            $lines[] = $this->description;
            $lines[] = '';
        }
        $lines[] = 'Usage:';
        $lines[] = '  ' . $this->script . ($parts === [] ? '' : ' ' . implode(' ', $parts));

        $options = [];
        foreach ($this->flagDescriptions as $name => $description) {
            $options['--' . $name] = $description;
        }
        foreach ($this->valueDescriptions as $name => $description) {
            $options['--' . $name . ' <' . $name . '>'] = $description;
        }
        if ($options !== []) {
            $lines[] = '';
            $lines[] = 'Options:';
            array_push($lines, ...self::rows($options));
        }
        if ($this->positionalDescriptions !== []) {
            $lines[] = '';
            $lines[] = 'Arguments:';
            array_push($lines, ...self::rows($this->positionalDescriptions));
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param array<string,string> $rows
     * @return list<string>
     */
    private static function rows(array $rows): array
    {
        $width = 0;
        foreach (array_keys($rows) as $name) {
            $width = max($width, strlen((string) $name));
        }
        $lines = [];
        foreach ($rows as $name => $description) {
            $lines[] = '  ' . str_pad((string) $name, $width) . ($description === '' ? '' : '  ' . $description);
        }
        return $lines;
    }

    /**
     * @param list<string>|array<string,string> $flags
     * @param list<string>|array<string,string> $values
     * @param list<string>|array<string,string> $positionals
     * @return array{array<string,string>,array<string,string>,array<string,string>}
     */
    private static function declarationDescriptions(array $flags, array $values, array $positionals, bool $includeHelp): array
    {
        $flagDescriptions = self::descriptions($flags);
        $valueDescriptions = self::descriptions($values);
        $positionalDescriptions = self::descriptions($positionals);

        if (array_key_exists(self::HELP, $valueDescriptions)) {
            throw new Ex('Option --help is reserved for the help convention');
        }
        if (array_key_exists(self::HELP, $positionalDescriptions)) {
            throw new Ex('Positional argument help is reserved for the help convention');
        }
        if ($includeHelp && !array_key_exists(self::HELP, $flagDescriptions)) {
            $flagDescriptions[self::HELP] = '';
        }
        if (($flagDescriptions[self::HELP] ?? null) === '') {
            $flagDescriptions[self::HELP] = 'Show this help';
        }

        return [$flagDescriptions, $valueDescriptions, $positionalDescriptions];
    }

    /**
     * @param list<string>|array<string,string> $declarations
     * @return array<string,string>
     */
    private static function descriptions(array $declarations): array
    {
        $normalized = [];
        foreach ($declarations as $name => $description) {
            if (is_int($name)) {
                if (!is_string($description)) {
                    throw new Ex('Argument declarations must be names or name => description pairs');
                }
                $name = $description;
                $description = '';
            } elseif (!is_string($description)) {
                throw new Ex('Argument declarations must be names or name => description pairs');
            }
            if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]*$/D', $name) !== 1) {
                throw new Ex(
                    "Option name \"{$name}\" must start with a letter or digit and contain only letters, digits, dashes or underscores",
                );
            }
            if (array_key_exists($name, $normalized)) {
                throw new Ex("Option --{$name} is declared more than once");
            }
            $normalized[$name] = $description;
        }
        return $normalized;
    }

    /**
     * @template T
     * @param list<string> $names
     * @param array<string,mixed> $taken
     * @param T $initial
     * @return array<string,T>
     */
    private static function declare(array $names, array $taken, mixed $initial): array
    {
        $declared = [];
        foreach ($names as $name) {
            if (isset($declared[$name]) || array_key_exists($name, $taken)) {
                throw new Ex("Option --{$name} is declared more than once");
            }
            $declared[$name] = $initial;
        }
        return $declared;
    }
}
