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
 * Unknown, repeated or malformed options throw `Kaly\Ex`, never exit: the
 * script decides the exit code. Short options, negation, repeated values,
 * typed values and subcommands remain out of scope; use symfony/console for them.
 */
final class Args
{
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
     * Flags, values and positionals accept the historical list of names or a
     * map of name => description. Self-documenting declarations add `--help`
     * automatically; list-only legacy declarations keep their historical behavior.
     *
     * @param list<string> $argv Arguments as PHP provides them, starting with the script
     * @param list<string>|array<string,string> $flags Options without a value
     * @param list<string>|array<string,string> $values Options requiring a value
     * @param list<string>|array<string,string> $positionals Positional argument descriptions
     * @param string $description Script description shown before usage
     * @throws Ex When the arguments do not match the declared options
     */
    public static function parse(
        array $argv,
        array $flags = [],
        array $values = [],
        array $positionals = [],
        string $description = '',
    ): self {
        [$flagDescriptions, $valueDescriptions, $positionalDescriptions] = self::declarationDescriptions(
            $flags,
            $values,
            $positionals,
            $description,
        );

        $declaredFlags = self::declare(array_keys($flagDescriptions), [], false);
        $declaredValues = self::declare(array_keys($valueDescriptions), $declaredFlags, null);
        $positionalsParsed = [];
        $seen = [];

        $args = array_slice($argv, 1);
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
                throw new Ex("Unknown option {$arg}");
            }

            $name = substr($arg, 2);
            $inline = null;
            $equals = strpos($name, '=');
            if ($equals !== false) {
                $inline = substr($name, $equals + 1);
                $name = substr($name, 0, $equals);
            }
            if (isset($seen[$name])) {
                throw new Ex("Option --{$name} is given more than once");
            }
            $seen[$name] = true;

            if (array_key_exists($name, $declaredFlags)) {
                if ($inline !== null) {
                    throw new Ex("Option --{$name} does not take a value");
                }
                $declaredFlags[$name] = true;
            } elseif (array_key_exists($name, $declaredValues)) {
                if ($inline === null) {
                    $next = $args[$i + 1] ?? null;
                    if ($next === null || $next !== '-' && str_starts_with($next, '-')) {
                        throw new Ex("Option --{$name} requires a value");
                    }
                    $inline = $next;
                    $i++;
                }
                $declaredValues[$name] = $inline;
            } else {
                throw new Ex("Unknown option --{$name}");
            }
        }

        return new self(
            $declaredFlags,
            $declaredValues,
            $positionalsParsed,
            $flagDescriptions,
            $valueDescriptions,
            $positionalDescriptions,
            $description,
            is_string($argv[0] ?? null) && $argv[0] !== '' ? $argv[0] : 'script.php',
        );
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
     * A required positional argument, counted from 0
     *
     * @throws Ex When the argument is missing
     */
    public function positional(int $index): string
    {
        return $this->positionals[$index] ?? throw new Ex('Missing argument ' . ($index + 1));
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
    private static function declarationDescriptions(array $flags, array $values, array $positionals, string $description): array
    {
        $selfDocumenting = $description !== '' || self::hasDescriptions($flags) || self::hasDescriptions($values) || $positionals !== [];
        $flagDescriptions = self::descriptions($flags);
        $valueDescriptions = self::descriptions($values);
        if ($selfDocumenting && !array_key_exists('help', $flagDescriptions) && !array_key_exists('help', $valueDescriptions)) {
            $flagDescriptions['help'] = 'Show this help';
        } elseif (($flagDescriptions['help'] ?? null) === '') {
            $flagDescriptions['help'] = 'Show this help';
        }

        return [$flagDescriptions, $valueDescriptions, self::descriptions($positionals)];
    }

    /**
     * @param list<string>|array<string,string> $declarations
     */
    private static function hasDescriptions(array $declarations): bool
    {
        foreach ($declarations as $name => $_) {
            if (!is_int($name)) {
                return true;
            }
        }
        return false;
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
