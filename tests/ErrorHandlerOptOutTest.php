<?php

declare(strict_types=1);

namespace Kaly\Tests;

use ErrorException;
use Kaly\Core\App;
use Kaly\Core\ErrorHandler;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Kaly owns PHP's global error handling by default, and must be able to hand
 * it back to a host runtime without touching anything.
 */
class ErrorHandlerOptOutTest extends TestCase
{
    private const BASE = __DIR__ . '/data/apps/logs';

    /**
     * @param string|null $seen Receives the message handled by the host
     */
    private static function hostHandler(?string &$seen): callable
    {
        return static function (int $errno, string $errstr) use (&$seen): bool {
            $seen = $errstr;
            return true;
        };
    }

    protected function tearDown(): void
    {
        ErrorHandler::restoreDefaults();
    }

    public function testDefaultBootConvertsPhpErrorsToExceptions(): void
    {
        $app = App::create(self::BASE, false)->boot();
        try {
            $this->expectException(ErrorException::class);
            trigger_error('kaly-owned', E_USER_NOTICE);
        } finally {
            $app->shutdown();
        }
    }

    public function testDisabledErrorHandlingLeavesTheHostHandlerInPlace(): void
    {
        $seen = null;
        set_error_handler(self::hostHandler($seen));
        try {
            $level = error_reporting();
            $display = ini_get('display_errors');

            $app = App::create(self::BASE, false)->errorHandling(false)->boot();
            $this->assertSame($level, error_reporting());
            $this->assertSame($display, ini_get('display_errors'));

            trigger_error('host-owned', E_USER_NOTICE);
            $this->assertSame('host-owned', $seen);

            $app->shutdown();
            $seen = null;
            trigger_error('still-host', E_USER_NOTICE);
            $this->assertSame('still-host', $seen);
        } finally {
            restore_error_handler();
        }
    }

    public function testAFailedBootLeavesTheHostHandlerWhenOptedOut(): void
    {
        $seen = null;
        set_error_handler(self::hostHandler($seen));
        try {
            $app = App::create(self::BASE, false)
                ->errorHandling(false)
                ->onBoot(static function (): void {
                    throw new RuntimeException('boot failed');
                });

            try {
                $app->boot();
                $this->fail('boot must fail');
            } catch (RuntimeException $e) {
                $this->assertSame('boot failed', $e->getMessage());
            }

            trigger_error('after-failure', E_USER_NOTICE);
            $this->assertSame('after-failure', $seen);
        } finally {
            restore_error_handler();
        }
    }

    public function testAFailedBootKeepsOwnershipUntilShutdown(): void
    {
        $seen = null;
        set_error_handler(self::hostHandler($seen));
        try {
            $app = App::create(self::BASE, false)->onBoot(static function (): void {
                throw new RuntimeException('boot failed');
            });

            try {
                $app->boot();
                $this->fail('boot must fail');
            } catch (RuntimeException) {
                // Expected: Kaly configured the handler before booting
            }

            try {
                trigger_error('kaly-owns', E_USER_NOTICE);
                $this->fail('Kaly must still own errors after a failed boot');
            } catch (ErrorException $e) {
                $this->assertSame('kaly-owns', $e->getMessage());
            }

            $app->shutdown();
            $seen = null;
            trigger_error('host-back', E_USER_NOTICE);
            $this->assertSame('host-back', $seen);
        } finally {
            restore_error_handler();
        }
    }
}
