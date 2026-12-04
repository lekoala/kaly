<?php

declare(strict_types=1);

namespace Kaly\Tests;

use InvalidArgumentException;
use Kaly\Core\Feedback\Flash;
use Kaly\Core\Feedback\Message;
use Kaly\Core\Feedback\MessageType;
use Kaly\Ex;
use Kaly\Http\Session\ArraySession;
use Kaly\I18n\LocalizedTranslator;
use Kaly\I18n\Translatable;
use Kaly\I18n\TranslationKey;
use Kaly\I18n\Translator;
use Kaly\I18n\TranslatorInterface;
use PHPUnit\Framework\TestCase;

enum FeedbackTranslationKey: string implements TranslationKey
{
    case Saved = 'product.saved';

    public function id(): string
    {
        return $this->value;
    }

    public function domain(): string
    {
        return 'products';
    }
}

final class FeedbackSpyTranslator implements TranslatorInterface
{
    /** @var list<array{0:string,1:array<string,mixed>,2:?string,3:?string}> */
    public array $calls = [];

    public function translate(string $message, array $parameters = [], ?string $domain = null, ?string $locale = null): string
    {
        $this->calls[] = [$message, $parameters, $domain, $locale];
        return "translated:{$message}";
    }
}

class FeedbackTest extends TestCase
{
    private function translator(): Translator
    {
        $translator = new Translator('en');
        $translator->addToCatalog('products', 'en', [
            'product.saved' => 'Product %name% saved',
        ]);
        $translator->addToCatalog('products', 'fr', [
            'product.saved' => 'Produit %name% enregistré',
        ]);
        return $translator;
    }

    public function testLiteralStringsNeverCallTheTranslator(): void
    {
        $spy = new FeedbackSpyTranslator();
        $i18n = new LocalizedTranslator($spy, 'fr');
        $message = Message::success('Product saved.');

        $this->assertSame(MessageType::Success, $message->type);
        $this->assertSame('Product saved.', $message->translate($i18n));
        $this->assertSame('Product saved.', $i18n->resolve($message));
        $this->assertSame([], $spy->calls);
    }

    public function testTypedKeyTranslatesWithParametersAndDomain(): void
    {
        $spy = new FeedbackSpyTranslator();
        $i18n = new LocalizedTranslator($spy, 'fr');
        $message = Message::success(FeedbackTranslationKey::Saved, parameters: ['%name%' => 'Acme']);

        $this->assertSame('translated:product.saved', $message->translate($i18n));
        $this->assertSame([['product.saved', ['%name%' => 'Acme'], 'products', 'fr']], $spy->calls);
    }

    public function testExplicitTranslationUsesThePresentationLocaleAfterSessionStorage(): void
    {
        $translator = $this->translator();
        $flash = new Flash();
        $session = new ArraySession();
        $message = Message::translation(
            MessageType::Success,
            'product.saved',
            parameters: ['%name%' => 'Acme'],
            domain: 'products',
            fallback: 'Product saved',
        );

        $flash->add($session, $message);
        $restored = $flash->consume($session)[0];

        $this->assertSame('Product Acme saved', $restored->translate(new LocalizedTranslator($translator, 'en')));
        $this->assertSame('Produit Acme enregistré', $restored->translate(new LocalizedTranslator($translator, 'fr')));
    }

    public function testMissingTranslationUsesTheFallback(): void
    {
        $message = Message::translation(MessageType::Warning, 'missing.key', fallback: 'The operation partially succeeded');

        $this->assertSame('The operation partially succeeded', $message->translate(new LocalizedTranslator($this->translator(), 'en')));
    }

    public function testMissingTranslationWithoutAFallbackKeepsTheMessageId(): void
    {
        $message = Message::translation(MessageType::Error, 'missing.key');

        $this->assertSame('missing.key', $message->translate(new LocalizedTranslator($this->translator(), 'en')));
    }

    public function testCustomTranslatableWorksImmediatelyButIsNotPortable(): void
    {
        $translatable = new class() implements Translatable {
            public function translate(LocalizedTranslator $i18n): string
            {
                return 'custom:' . $i18n->locale();
            }
        };
        $message = Message::info($translatable);

        $this->assertSame('custom:fr', $message->translate(new LocalizedTranslator($this->translator(), 'fr')));
        $this->assertFalse($message->isPortable());

        $this->expectException(Ex::class);
        (new Flash())->add(new ArraySession(), $message);
    }

    public function testCustomTranslatableCanBeExplicitlyMaterializedBeforeStorage(): void
    {
        $translatable = new class() implements Translatable {
            public function translate(LocalizedTranslator $i18n): string
            {
                return 'custom:' . $i18n->locale();
            }
        };
        $session = new ArraySession();
        $flash = new Flash();
        $message = Message::info($translatable)->toLiteral(new LocalizedTranslator($this->translator(), 'fr'));

        $flash->add($session, $message);
        $restored = $flash->consume($session)[0];

        $this->assertTrue($restored->isPortable());
        $this->assertSame('custom:fr', $restored->translate(new LocalizedTranslator($this->translator(), 'en')));
    }

    public function testFlashStoresJsonSafeDataAndPreservesMessageOrder(): void
    {
        $session = new ArraySession();
        $flash = new Flash();
        $flash->add($session, Message::success('Saved'), Message::warning(FeedbackTranslationKey::Saved, parameters: ['%name%' => 'Acme']));
        $flash->add($session, Message::error('Failed'));

        $stored = $session->get(Flash::SESSION_KEY);
        $this->assertIsArray($stored);
        $json = json_encode($stored);
        $this->assertIsString($json);
        $this->assertSame($stored, json_decode($json, true));

        $messages = $flash->consume($session);
        $this->assertSame(
            [MessageType::Success, MessageType::Warning, MessageType::Error],
            array_map(static fn(Message $message): MessageType => $message->type, $messages),
        );
    }

    public function testConsumptionIsExplicitAndOneTime(): void
    {
        $session = new ArraySession();
        $flash = new Flash();
        $flash->add($session, Message::success('Saved'));

        $this->assertCount(1, $flash->consume($session));
        $this->assertSame([], $flash->consume($session));
        $this->assertFalse($session->has(Flash::SESSION_KEY));
    }

    public function testSessionsAreIsolated(): void
    {
        $first = new ArraySession();
        $second = new ArraySession();
        $flash = new Flash();
        $flash->add($first, Message::success('First only'));

        $this->assertSame([], $flash->consume($second));
        $this->assertCount(1, $flash->consume($first));
    }

    public function testObjectParametersAreNotPortable(): void
    {
        $message = Message::translation(MessageType::Success, 'product.saved', parameters: ['%name%' => new FeedbackStringableObject()]);

        $this->assertFalse($message->isPortable());
        $this->expectException(Ex::class);
        (new Flash())->add(new ArraySession(), $message);
    }

    public function testArrayParametersAreNotPortable(): void
    {
        $message = Message::translation(MessageType::Success, 'product.saved', parameters: ['%name%' => ['Acme']]);

        $this->assertFalse($message->isPortable());
    }

    public function testLiteralMessagesRejectTranslationOnlyData(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Message::success('Literal', parameters: ['%name%' => 'Acme']);
    }

    public function testMalformedStoredMessagesAreRejected(): void
    {
        $session = new ArraySession();
        $session->set(Flash::SESSION_KEY, [['type' => 'unknown', 'kind' => 'literal', 'text' => 'x']]);

        $this->expectException(Ex::class);
        (new Flash())->consume($session);
    }
}

class FeedbackStringableObject
{
    public function __toString(): string
    {
        return 'Acme';
    }
}
