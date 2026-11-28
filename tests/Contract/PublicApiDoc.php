<?php

declare(strict_types=1);

namespace Kaly\Tests\Contract;

/**
 * Contractual PHPDoc tags, normalized for the snapshot.
 *
 * This is deliberately not a PHPDoc parser: it keeps templates, generic
 * params/returns/vars, `@extends` and `@implements`, drops descriptions, and
 * ignores everything else. Kaly DI relies on these tags for static inference.
 */
final class PublicApiDoc
{
    /**
     * Contractual class tags: templates and generic ancestry.
     *
     * @return array{templates?: list<string>, extends?: string, implements?: string}
     */
    public static function classContract(string|false $doc): array
    {
        $contract = [];
        $templates = [];
        foreach (self::tags($doc) as [$tag, $body]) {
            if (str_starts_with($tag, 'template')) {
                $templates[] = self::normalize($body);
                continue;
            }
            if ($tag === 'extends' || $tag === 'implements') {
                [$type] = self::leadingType($body);
                if ($type !== '') {
                    $contract[$tag] = self::normalize($type);
                }
            }
        }
        if ($templates !== []) {
            $contract['templates'] = $templates;
        }
        return $contract;
    }

    /**
     * Contractual method tags, as a readable suffix: templates, generic
     * parameters and return types that the native signature cannot express.
     *
     * @param list<string> $inheritedTemplates
     */
    public static function methodContract(string|false $doc, array $inheritedTemplates): string
    {
        $tags = self::tags($doc);
        $templateBodies = $inheritedTemplates;
        foreach ($tags as [$tag, $body]) {
            if (str_starts_with($tag, 'template')) {
                $templateBodies[] = self::normalize($body);
            }
        }
        $templates = self::templateNames($templateBodies);

        $contract = [];
        foreach ($tags as [$tag, $body]) {
            if (str_starts_with($tag, 'template')) {
                $contract[] = '@' . $tag . ' ' . self::normalize($body);
                continue;
            }
            if ($tag === 'param') {
                [$type, $rest] = self::leadingType($body);
                if (!self::isContractualType($type, $templates) || preg_match('/^\$([A-Za-z_][A-Za-z0-9_]*)/', $rest, $match) !== 1) {
                    continue;
                }
                $contract[] = '@param ' . self::normalize($type) . ' $' . $match[1];
                continue;
            }
            if ($tag === 'return') {
                [$type] = self::leadingType($body);
                if (self::isContractualType($type, $templates)) {
                    $contract[] = '@return ' . self::normalize($type);
                }
            }
        }
        return implode('; ', $contract);
    }

    /**
     * Contractual property or constant tag, as a readable suffix.
     *
     * @param list<string> $templates
     */
    public static function varContract(string|false $doc, array $templates): string
    {
        foreach (self::tags($doc) as [$tag, $body]) {
            if ($tag !== 'var') {
                continue;
            }
            [$type] = self::leadingType($body);
            if (self::isContractualType($type, $templates)) {
                return ' // @var ' . self::normalize($type);
            }
        }
        return '';
    }

    /**
     * @param list<string> $templates
     * @return list<string>
     */
    public static function templateNames(array $templates): array
    {
        $names = [];
        foreach ($templates as $template) {
            if (preg_match('/^([A-Za-z_][A-Za-z0-9_]*)/', $template, $match) === 1) {
                $names[] = $match[1];
            }
        }
        return $names;
    }

    /**
     * @return list<array{string, string}>
     */
    private static function tags(string|false $doc): array
    {
        if (!is_string($doc)) {
            return [];
        }
        $tags = [];
        foreach (preg_split('/\R/', $doc) ?: [] as $line) {
            $line = ltrim(trim($line), '* ');
            if (
                preg_match('/^@(template(?:-covariant|-contravariant)?|extends|implements|param|return|var)\b(.*)$/', $line, $match) === 1
            ) {
                $tags[] = [$match[1], trim($match[2])];
            }
        }
        return $tags;
    }

    /**
     * The leading type of a PHPDoc tag: stops at the first space outside
     * generics, array shapes, callable signatures and parentheses.
     *
     * @return array{string, string} The type and the remaining text
     */
    private static function leadingType(string $text): array
    {
        $text = trim($text);
        $depth = 0;
        $length = strlen($text);
        $index = 0;
        for (; $index < $length; $index++) {
            $character = $text[$index];
            if (str_contains('<{([', $character)) {
                $depth++;
                continue;
            }
            if (str_contains('>})]', $character)) {
                $depth = max(0, $depth - 1);
                continue;
            }
            if ($depth === 0 && ($character === ' ' || $character === "\t")) {
                break;
            }
        }
        return [substr($text, 0, $index), ltrim(substr($text, $index))];
    }

    /**
     * A type is contractual when it carries more than the native signature:
     * generics, array shapes, class strings, refined scalars or a template
     * variable.
     *
     * @param list<string> $templates
     */
    private static function isContractualType(string $type, array $templates): bool
    {
        if (
            str_contains($type, '<')
            || str_contains($type, '{')
            || str_contains($type, 'class-string')
            || str_starts_with($type, 'non-empty-')
        ) {
            return true;
        }
        foreach ($templates as $template) {
            if (preg_match('/\b' . preg_quote($template, '/') . '\b/', $type) === 1) {
                return true;
            }
        }
        return false;
    }

    private static function normalize(string $text): string
    {
        return ltrim(trim((string) preg_replace('/\s+/', ' ', $text)), '\\');
    }
}
