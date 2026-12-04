<?php

declare(strict_types=1);

namespace Kaly\Core\Feedback;

use InvalidArgumentException;
use Kaly\Core\MissingTranslation;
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
 * translated at presentation time. Parameters follow TranslatorInterface for
 * immediate translation; the portable subset accepted by Flash is limited to
 * null and scalar values. Custom Translatable values are supported for
 * immediate feedback, but they are application objects and cannot be stored by
 * Flash unless they are first materialized with toLiteral().
 *
 * @experimental The feedback contract is being proven with consumers
 *
 * @phpstan-type FeedbackParameters array<string,mixed>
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

    /**
     * @param FeedbackParameters $parameters
     */
    private function __construct(
        public MessageType $type,
        private ?string $literal = null,
        private string $messageId = '',
        private array $parameters = [],
        private ?string $domain = null,
        private ?string $fallback = null,
        private ?Translatable $translatable = null,
    ) {}

    /** @param FeedbackParameters $parameters */
    public static function success(string|TranslationKey|Translatable $content, array $parameters = [], ?string $fallback = null): self
    {
        return self::of(MessageType::Success, $content, $parameters, $fallback);
    }

    /** @param FeedbackParameters $parameters */
    public static function info(string|TranslationKey|Translatable $content, array $parameters = [], ?string $fallback = null): self
    {
        return self::of(MessageType::Info, $content, $parameters, $fallback);
    }

    /** @param FeedbackParameters $parameters */
    public static function warning(string|TranslationKey|Translatable $content, array $parameters = [], ?string $fallback = null): self
    {
        return self::of(MessageType::Warning, $content, $parameters, $fallback);
    }

    /** @param FeedbackParameters $parameters */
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
     * @param FeedbackParameters $parameters
     */
    public static function translation(
        MessageType $type,
        string $messageId,
        array $parameters = [],
        ?string $domain = null,
        ?string $fallback = null,
    ): self {
        return self::catalog($type, $messageId, $parameters, $domain, $fallback);
    }

    /**
     * Translate with the locale bound to the current presentation.
     */
    public function translate(LocalizedTranslator $i18n): string
    {
        if ($this->translatable !== null) {
            return $this->translatable->translate($i18n);
        }
        if ($this->literal !== null) {
            return $this->literal;
        }

        $translated = $i18n->translate($this->messageId, $this->parameters, $this->domain);

        return MissingTranslation::resolve($this->messageId, $this->parameters, $translated, $this->fallback);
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
        return new self($this->type, literal: $this->translate($i18n));
    }

    /**
     * Whether the message can be represented with JSON-safe data only.
     */
    public function isPortable(): bool
    {
        if (
            $this->translatable !== null
            || !self::isStringKeyedArray($this->parameters)
            || !self::hasPortableParameters($this->parameters)
        ) {
            return false;
        }

        // Native JSON validation catches invalid UTF-8 and non-finite numbers
        // without growing a serialization framework.
        return json_encode($this->portableData()) !== false;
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

        return $this->portableData();
    }

    /**
     * @return StoredMessage
     */
    private function portableData(): array
    {
        if ($this->literal !== null) {
            return [
                'type' => $this->type->value,
                'kind' => self::KIND_LITERAL,
                'text' => $this->literal,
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
        $type = is_string($typeValue) ? MessageType::tryFrom($typeValue) : null;
        if ($type === null) {
            self::invalidStoredMessage();
        }

        $kind = $data['kind'] ?? null;
        if ($kind === self::KIND_LITERAL) {
            $text = $data['text'] ?? null;
            if (!is_string($text)) {
                self::invalidStoredMessage();
            }
            return self::restored(new self($type, literal: $text));
        }

        if ($kind !== self::KIND_TRANSLATION) {
            self::invalidStoredMessage();
        }

        $messageId = $data['messageId'] ?? null;
        $parameters = $data['parameters'] ?? [];
        $domain = $data['domain'] ?? null;
        $fallback = $data['fallback'] ?? null;
        if (!is_string($messageId) || $messageId === '' || !is_array($parameters)) {
            self::invalidStoredMessage();
        }
        if (!self::isStringKeyedArray($parameters) || !self::hasPortableParameters($parameters)) {
            self::invalidStoredMessage();
        }
        if ($domain !== null && !is_string($domain) || $fallback !== null && !is_string($fallback)) {
            self::invalidStoredMessage();
        }

        return self::restored(new self($type, messageId: $messageId, parameters: $parameters, domain: $domain, fallback: $fallback));
    }

    private static function restored(self $message): self
    {
        if (!$message->isPortable()) {
            self::invalidStoredMessage();
        }
        return $message;
    }

    private static function invalidStoredMessage(): never
    {
        throw new Ex('Invalid feedback message storage');
    }

    /**
     * @param FeedbackParameters $parameters
     */
    private static function of(MessageType $type, string|TranslationKey|Translatable $content, array $parameters, ?string $fallback): self
    {
        // Match LocalizedTranslator::resolve(): behaviour-bearing objects win
        // over typed ids when a value implements both contracts.
        if ($content instanceof Translatable) {
            if ($parameters !== [] || $fallback !== null) {
                throw new InvalidArgumentException('Custom translatable feedback carries its own translation data');
            }
            return new self($type, translatable: $content);
        }

        if ($content instanceof TranslationKey) {
            return self::catalog($type, $content->id(), $parameters, $content->domain(), $fallback);
        }

        if ($parameters !== [] || $fallback !== null) {
            throw new InvalidArgumentException('Literal feedback does not use translation parameters or fallbacks');
        }
        return new self($type, literal: $content);
    }

    /**
     * @param FeedbackParameters $parameters
     */
    private static function catalog(MessageType $type, string $messageId, array $parameters, ?string $domain, ?string $fallback): self
    {
        if ($messageId === '') {
            throw new InvalidArgumentException('Feedback message id must not be empty');
        }
        return new self($type, messageId: $messageId, parameters: $parameters, domain: $domain, fallback: $fallback);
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
            if ($value !== null && !is_scalar($value)) {
                return false;
            }
        }
        return true;
    }
}
