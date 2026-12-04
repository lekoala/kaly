<?php

declare(strict_types=1);

namespace Kaly\Core\Feedback;

use InvalidArgumentException;
use Kaly\Ex;
use Kaly\I18n\LocalizedTranslator;
use Kaly\I18n\Translatable;
use Kaly\I18n\TranslationKey;

/**
 * Immutable user-facing feedback.
 *
 * A string passed to a severity factory is always literal text. Catalog
 * lookups happen only through a typed TranslationKey or through the explicit
 * translation() factory, never by reinterpreting a plain string.
 *
 * Messages based on a message id keep a portable representation and can be
 * translated at presentation time. Custom Translatable values are supported
 * for immediate feedback, but they are application objects and cannot be
 * stored by Flash unless they are first materialized with toLiteral().
 *
 * @experimental The feedback contract is being proven with consumers
 *
 * @phpstan-type StoredMessage array{
 *     type: string,
 *     kind: string,
 *     text?: string,
 *     messageId?: string,
 *     parameters?: array<string,mixed>,
 *     domain?: ?string,
 *     fallback?: ?string
 * }
 */
final readonly class Message implements Translatable
{
    private const KIND_LITERAL = 'literal';
    private const KIND_TRANSLATION = 'translation';
    private const KIND_TRANSLATABLE = 'translatable';

    /**
     * @param array<string,mixed> $parameters
     */
    private function __construct(
        public MessageType $type,
        private string $kind,
        private string $text = '',
        private string $messageId = '',
        private array $parameters = [],
        private ?string $domain = null,
        private ?string $fallback = null,
        private ?Translatable $translatable = null,
    ) {}

    /**
     * @param array<string,mixed> $parameters
     */
    public static function success(string|TranslationKey|Translatable $content, array $parameters = [], ?string $fallback = null): self
    {
        return self::of(MessageType::Success, $content, $parameters, $fallback);
    }

    /**
     * @param array<string,mixed> $parameters
     */
    public static function info(string|TranslationKey|Translatable $content, array $parameters = [], ?string $fallback = null): self
    {
        return self::of(MessageType::Info, $content, $parameters, $fallback);
    }

    /**
     * @param array<string,mixed> $parameters
     */
    public static function warning(string|TranslationKey|Translatable $content, array $parameters = [], ?string $fallback = null): self
    {
        return self::of(MessageType::Warning, $content, $parameters, $fallback);
    }

    /**
     * @param array<string,mixed> $parameters
     */
    public static function error(string|TranslationKey|Translatable $content, array $parameters = [], ?string $fallback = null): self
    {
        return self::of(MessageType::Error, $content, $parameters, $fallback);
    }

    /**
     * Create feedback from an explicit translation identifier.
     *
     * This is the escape hatch for free-form catalog ids. Prefer a typed
     * TranslationKey with the severity factories when the application owns an
     * enum of messages.
     *
     * @param array<string,mixed> $parameters
     */
    public static function translation(
        MessageType $type,
        string $messageId,
        array $parameters = [],
        ?string $domain = null,
        ?string $fallback = null,
    ): self {
        if ($messageId === '') {
            throw new InvalidArgumentException('Feedback message id must not be empty');
        }
        return new self(
            $type,
            self::KIND_TRANSLATION,
            messageId: $messageId,
            parameters: $parameters,
            domain: $domain,
            fallback: $fallback,
        );
    }

    /**
     * Translate with the locale bound to the current presentation.
     */
    public function translate(LocalizedTranslator $i18n): string
    {
        if ($this->translatable !== null) {
            return $this->translatable->translate($i18n);
        }
        if ($this->kind === self::KIND_LITERAL) {
            return $this->text;
        }

        $translated = $i18n->translate($this->messageId, $this->parameters, $this->domain);

        // TranslatorInterface returns the id for a missing entry. A feedback
        // fallback then wins because it is the always displayable text.
        return $translated === $this->messageId && $this->fallback !== null ? $this->fallback : $translated;
    }

    /**
     * Materialize the current text as literal feedback.
     *
     * This deliberately freezes the current locale. It is the explicit escape
     * hatch for storing a custom Translatable value that has no portable
     * representation; catalog-backed messages normally stay unchanged and are
     * translated when presented instead.
     */
    public function toLiteral(LocalizedTranslator $i18n): self
    {
        return new self($this->type, self::KIND_LITERAL, text: $this->translate($i18n));
    }

    /**
     * Whether the message can be represented with JSON-safe data only.
     */
    public function isPortable(): bool
    {
        return (
            $this->kind !== self::KIND_TRANSLATABLE
            && self::isStringKeyedArray($this->parameters)
            && self::hasPortableParameters($this->parameters)
        );
    }

    /**
     * Export a serialization-safe representation for session storage.
     *
     * @return StoredMessage
     */
    public function toArray(): array
    {
        if (!$this->isPortable()) {
            throw new Ex('Cannot store a non-portable feedback message');
        }

        if ($this->kind === self::KIND_LITERAL) {
            return [
                'type' => $this->type->value,
                'kind' => self::KIND_LITERAL,
                'text' => $this->text,
            ];
        }

        return [
            'type' => $this->type->value,
            'kind' => self::KIND_TRANSLATION,
            'messageId' => $this->messageId,
            'parameters' => $this->parameters,
            'domain' => $this->domain,
            'fallback' => $this->fallback,
        ];
    }

    /**
     * Restore a message exported by toArray().
     *
     * @param array<mixed,mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $typeValue = $data['type'] ?? null;
        if (!is_string($typeValue)) {
            throw new Ex('Invalid feedback message type');
        }
        $type = MessageType::tryFrom($typeValue);
        if ($type === null) {
            throw new Ex('Invalid feedback message type');
        }

        $kind = $data['kind'] ?? null;
        if ($kind === self::KIND_LITERAL) {
            $text = $data['text'] ?? null;
            if (!is_string($text)) {
                throw new Ex('Invalid literal feedback message');
            }
            return new self($type, self::KIND_LITERAL, text: $text);
        }

        if ($kind !== self::KIND_TRANSLATION) {
            throw new Ex('Invalid feedback message kind');
        }

        $messageId = $data['messageId'] ?? null;
        $parameters = $data['parameters'] ?? [];
        $domain = $data['domain'] ?? null;
        $fallback = $data['fallback'] ?? null;
        if (!is_string($messageId) || $messageId === '' || !is_array($parameters)) {
            throw new Ex('Invalid translated feedback message');
        }
        if (!self::isStringKeyedArray($parameters) || !self::hasPortableParameters($parameters)) {
            throw new Ex('Invalid translated feedback message');
        }
        if ($domain !== null && !is_string($domain) || $fallback !== null && !is_string($fallback)) {
            throw new Ex('Invalid translated feedback message');
        }

        return new self(
            $type,
            self::KIND_TRANSLATION,
            messageId: $messageId,
            parameters: $parameters,
            domain: $domain,
            fallback: $fallback,
        );
    }

    /**
     * @param array<string,mixed> $parameters
     */
    private static function of(MessageType $type, string|TranslationKey|Translatable $content, array $parameters, ?string $fallback): self
    {
        // Match LocalizedTranslator::resolve(): behaviour-bearing objects win
        // over typed ids when a value implements both contracts.
        if ($content instanceof Translatable) {
            if ($parameters !== [] || $fallback !== null) {
                throw new InvalidArgumentException('Custom translatable feedback carries its own translation data');
            }
            return new self($type, self::KIND_TRANSLATABLE, translatable: $content);
        }

        if ($content instanceof TranslationKey) {
            if ($content->id() === '') {
                throw new InvalidArgumentException('Feedback message id must not be empty');
            }
            return new self(
                $type,
                self::KIND_TRANSLATION,
                messageId: $content->id(),
                parameters: $parameters,
                domain: $content->domain(),
                fallback: $fallback,
            );
        }

        if ($parameters !== [] || $fallback !== null) {
            throw new InvalidArgumentException('Literal feedback does not use translation parameters or fallbacks');
        }
        return new self($type, self::KIND_LITERAL, text: $content);
    }

    /**
     * @phpstan-assert-if-true array<string,mixed> $value
     * @param array<mixed,mixed> $value
     */
    private static function isStringKeyedArray(array $value): bool
    {
        foreach (array_keys($value) as $key) {
            if (!is_string($key)) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array<string,mixed> $parameters
     */
    private static function hasPortableParameters(array $parameters): bool
    {
        foreach ($parameters as $value) {
            if (!self::isPortableValue($value)) {
                return false;
            }
        }
        return true;
    }

    private static function isPortableValue(mixed $value): bool
    {
        if ($value === null || is_string($value) || is_int($value) || is_bool($value)) {
            return true;
        }
        return is_float($value) && is_finite($value);
    }
}
