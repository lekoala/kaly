<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Core\App;
use Kaly\Core\ErrorHandler;
use Kaly\Di\Definitions;
use Kaly\Http\Session\SessionProviderInterface;
use Kaly\Router\TrailingSlash;
use Kaly\Test\MemorySessionProvider;
use Kaly\Test\TestClient;
use Kaly\Tests\Support\TempDir;
use Kaly\Util\Fs;
use PHPUnit\Framework\TestCase;

class FeedbackFlowTest extends TestCase
{
    private string $base;
    private App $app;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kaly-feedback-flow-' . uniqid();
        Fs::ensureDir($this->base . '/modules/Feedback');
        Fs::putFile($this->base . '/modules/Feedback/config.php', <<<'PHP'
            <?php
            declare(strict_types=1);
            use Kaly\Core\ModuleConfig;
            use Kaly\Router\Routes;
            use Kaly\Tests\Mocks\FeedbackFlowFixture;
            return static function (ModuleConfig $module): void {
                $module->mount('/')->routes(function (Routes $routes): void {
                    $routes->post('/save', [FeedbackFlowFixture::class, 'save']);
                    $routes->get('/feedback', [FeedbackFlowFixture::class, 'feedback']);
                });
            };
            PHP);

        $this->app = App::create($this->base, false)
            ->routing(TrailingSlash::Preserve, false)
            ->configure(static function (Definitions $di): void {
                $di->rebind(SessionProviderInterface::class, new MemorySessionProvider());
            })
            ->boot();
    }

    protected function tearDown(): void
    {
        TempDir::remove($this->base);
        ErrorHandler::restoreDefaults();
    }

    public function testPostRedirectGetConsumesFeedbackOncePerClient(): void
    {
        $alice = TestClient::for($this->app);
        $bob = TestClient::for($this->app);

        $alice->post('/save')->assertStatus(303)->assertLocation('/feedback');

        // Bob has his own session and cannot consume Alice's queued feedback
        $bob->get('/feedback')->assertStatus(200)->assertBody('feedback:none');

        $alice->followRedirect()->assertStatus(200)->assertBody('feedback:success:Product saved.');

        // Rendering consumed explicitly once: a refresh does not repeat it
        $alice->get('/feedback')->assertStatus(200)->assertBody('feedback:none');
        $bob->get('/feedback')->assertStatus(200)->assertBody('feedback:none');
    }
}
