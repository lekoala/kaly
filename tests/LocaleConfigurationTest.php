<?php

declare(strict_types=1);

namespace Kaly\Tests;

use InvalidArgumentException;
use Kaly\Core\App;
use Kaly\Util\Env;
use PHPUnit\Framework\TestCase;

/**
 * The application locales are configuration, not request data: a malformed or
 * duplicated entry is rejected when it is configured, not silently repaired
 * into a router and a resolver that disagree.
 */
class LocaleConfigurationTest extends TestCase
{
    private ?string $previous = null;

    protected function setUp(): void
    {
        $previous = $_ENV[App::ENV_LOCALES] ?? null;
        $this->previous = is_string($previous) ? $previous : null;
        $_ENV[App::ENV_LOCALES] = '';
    }

    protected function tearDown(): void
    {
        if ($this->previous === null) {
            unset($_ENV[App::ENV_LOCALES]);
        } else {
            $_ENV[App::ENV_LOCALES] = $this->previous;
        }
    }

    public function testValidLocalesAreNormalized(): void
    {
        $app = App::create(__DIR__, false)->locales(['FR_be', 'en']);

        $this->assertSame(['fr-be', 'en'], $app->getLocales());
    }

    public function testMalformedLocaleFailsWhenConfigured(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Invalid locale '!!'");

        App::create(__DIR__, false)->locales(['en', '!!']);
    }

    public function testDuplicateLocaleFailsAfterNormalization(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Duplicate locale 'fr-be'");

        App::create(__DIR__, false)->locales(['fr-BE', 'fr_BE']);
    }

    public function testMalformedEnvironmentLocaleFailsAtConstruction(): void
    {
        Env::set(App::ENV_LOCALES, 'en,!!');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Invalid locale '!!'");

        App::create(__DIR__, false);
    }

    public function testDuplicateEnvironmentLocaleFailsAtConstruction(): void
    {
        Env::set(App::ENV_LOCALES, 'fr-BE,fr_BE');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Duplicate locale 'fr-be'");

        App::create(__DIR__, false);
    }

    public function testEmptyConfigurationIsAllowed(): void
    {
        $app = App::create(__DIR__, false)->locales([]);

        $this->assertSame([], $app->getLocales());
    }
}
