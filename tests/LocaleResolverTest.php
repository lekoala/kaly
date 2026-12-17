<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\I18n\LocaleResolver;
use Nyholm\Psr7\ServerRequest as BaseServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

class LocaleResolverTest extends TestCase
{
    private function request(?string $acceptLanguage = null): ServerRequestInterface
    {
        $request = new BaseServerRequest('GET', '/');
        if ($acceptLanguage !== null) {
            $request = $request->withHeader('Accept-Language', $acceptLanguage);
        }
        return $request;
    }

    public function testRouteLocaleWins(): void
    {
        $resolver = new LocaleResolver('en', ['en', 'fr']);
        $request = $this->request('fr')->withAttribute(LocaleResolver::ATTR_LOCALE_REQUEST, 'fr');

        $this->assertSame('en', $resolver->resolve($request, 'en'));
    }

    public function testMiddlewareAttributeComesBeforeHeaders(): void
    {
        $resolver = new LocaleResolver('en', ['en', 'fr']);
        $request = $this->request('fr')->withAttribute(LocaleResolver::ATTR_LOCALE_REQUEST, 'en');

        $this->assertSame('en', $resolver->resolve($request));
    }

    public function testNegotiatesAcceptLanguage(): void
    {
        $resolver = new LocaleResolver('en', ['en', 'fr']);

        $this->assertSame('fr', $resolver->resolve($this->request('fr')));
        // en-US matches the supported en
        $this->assertSame('en', $resolver->resolve($this->request('en-US')));
    }

    public function testNegotiationAndImposedLocalesKeepConfiguredSpelling(): void
    {
        $resolver = new LocaleResolver('en', ['en', 'fr_BE', 'nl']);
        $request = $this->request('en;q=0, fr-BE;q=0.8, nl;q=0.8, *;q=0.2');
        $this->assertSame('fr_BE', $resolver->resolve($request));
        $this->assertSame('fr_BE', $resolver->resolve($request, 'FR-be'));
        $this->assertSame('fr_BE', $resolver->resolve($request->withAttribute(LocaleResolver::ATTR_LOCALE_REQUEST, 'fr-be')));
    }

    public function testRefusedLanguageFallsBackToDefault(): void
    {
        $resolver = new LocaleResolver('en', ['en', 'fr']);

        // fr;q=0 is a refusal, not a weak preference
        $this->assertSame('en', $resolver->resolve($this->request('en;q=0.8, fr;q=0')));
        // Only fr is allowed, but the client refused it
        $this->assertSame('en', (new LocaleResolver('en', ['fr']))->resolve($this->request('fr;q=0')));
        // Whitespace and uppercase parameters are parsed
        $this->assertSame('fr', $resolver->resolve($this->request('fr; Q=1.0')));
    }

    public function testFallsBackToDefault(): void
    {
        $resolver = new LocaleResolver('en', ['en', 'fr']);

        // No preference at all
        $this->assertSame('en', $resolver->resolve($this->request()));
        // Wildcard is not a usable preference
        $this->assertSame('en', $resolver->resolve($this->request('*')));
        // Not in the allowed list
        $this->assertSame('en', $resolver->resolve($this->request('de')));
        // Imposed but not allowed
        $this->assertSame('en', $resolver->resolve($this->request(), 'de'));
        // Malformed
        $this->assertSame('en', $resolver->resolve($this->request(), '!!'));
    }

    public function testWithoutAllowedLocalesAnyParseableLocalePasses(): void
    {
        $resolver = new LocaleResolver('en');

        $this->assertSame('de', $resolver->resolve($this->request('de')));
        $this->assertSame('zh-Hant-TW', $resolver->resolve($this->request(), 'zh-Hant-TW'));
        $this->assertSame('en', $resolver->resolve($this->request(), '!!'));
    }

    public function testNoStateLeaksBetweenRequests(): void
    {
        $resolver = new LocaleResolver('en', ['en', 'fr']);

        $this->assertSame('fr', $resolver->resolve($this->request('fr')));
        // A later request without preference is not affected by the previous one
        $this->assertSame('en', $resolver->resolve($this->request()));
    }

    public function testWorksWithAPlainPsr7Request(): void
    {
        $resolver = new LocaleResolver('en', ['en', 'fr']);
        $request = (new BaseServerRequest('GET', '/'))->withHeader('Accept-Language', 'fr');

        $this->assertSame('fr', $resolver->resolve($request));
    }
}
