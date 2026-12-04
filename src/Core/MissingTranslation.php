<?php

declare(strict_types=1);

namespace Kaly\Core;

use Stringable;

/**
 * @internal Shared interpretation of TranslatorInterface's missing-entry sentinel
 *
 * The contract does not expose catalog lookup. It only promises that a missing
 * id comes back as that id with parameters applied, so exact replacement is the
 * narrowest shared detection available without redesigning the interface.
 */
final class MissingTranslation
{
    /**
     * @param array<string,mixed> $parameters
     */
    public static function resolve(string $messageId, array $parameters, string $translated, ?string $fallback): string
    {
        if ($fallback !== null && self::isMissing($messageId, $parameters, $translated)) {
            return $fallback;
        }
        return $translated;
    }

    /**
     * @param array<string,mixed> $parameters
     */
    private static function isMissing(string $messageId, array $parameters, string $translated): bool
    {
        if ($translated === $messageId) {
            return true;
        }

        $sentinel = self::parameterizedIdentifier($messageId, $parameters);
        return $sentinel !== null && $translated === $sentinel;
    }

    /**
     * Mirror the native exact replacement when the parameter shape allows it.
     * Unsupported values only weaken detection; they never make resolution fail.
     *
     * @param array<string,mixed> $parameters
     */
    private static function parameterizedIdentifier(string $messageId, array $parameters): ?string
    {
        $replacements = [];
        foreach ($parameters as $name => $value) {
            if (!is_scalar($value) && !$value instanceof Stringable && $value !== null) {
                return null;
            }
            $replacements[$name] = (string) $value;
        }
        return strtr($messageId, $replacements);
    }
}
