<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Core\App;
use Kaly\Scaffold\Scaffolder;
use Kaly\Test\TestClient;
use Kaly\Tests\Support\TempDir;
use Kaly\Util\Fs;
use PHPUnit\Framework\TestCase;

use function escapeshellarg;
use function exec;
use function implode;
use function preg_match_all;
use function sprintf;
use function str_replace;
use function sys_get_temp_dir;
use function uniqid;
use function var_export;

use const DIRECTORY_SEPARATOR;
use const PHP_BINARY;
use const PREG_SET_ORDER;

/**
 * Keeps the first-feature guide executable without duplicating its sources.
 *
 * The complete PHP files live only in the Markdown examples. This test extracts
 * those exact blocks, checks their syntax and runs the final HTML-capable
 * feature through the in-process HTTP client.
 */
final class FirstFeatureGuideTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'kaly-first-feature-' . uniqid();
        Fs::ensureDir($this->dir);
    }

    protected function tearDown(): void
    {
        TempDir::remove($this->dir);
    }

    public function testGuideExamplesArePresentAndLinted(): void
    {
        $examples = self::examples();

        foreach ([
            'stage1/modules/Blog/src/Controller/ArticleController.php',
            'stage2/modules/Blog/src/Input/ListingInput.php',
            'stage2/modules/Blog/src/Controller/ArticleController.php',
            'stage3/modules/Blog/src/Controller/ArticleController.php',
            'stage4/tests/resources.php',
            'stage4/tests/Article.test.php',
            'stage5/modules/Blog/src/Controller/ArticleController.php',
            'stage5/modules/Blog/templates/article/show.phtml',
        ] as $path) {
            $this->assertArrayHasKey($path, $examples, "Missing first-feature example {$path}");
        }

        foreach ($examples as $path => $contents) {
            $lintFile = $this->dir . '/' . $path;
            Fs::putFile($lintFile, $contents);

            $output = [];
            $exit = 0;
            exec(sprintf('%s -l %s 2>&1', escapeshellarg(PHP_BINARY), escapeshellarg($lintFile)), $output, $exit);

            $this->assertSame(0, $exit, "{$path} does not lint: " . implode("\n", $output));
        }
    }

    public function testFinalExamplesRunAsAFeature(): void
    {
        $examples = self::examples();
        $base = $this->dir . '/app';
        Fs::ensureDir($base);
        Fs::putFile($base . '/composer.json', '{"name":"test/first-feature"}' . "\n");

        $scaffolder = new Scaffolder($base, false);
        $scaffolder->apply($scaffolder->planInit());
        $scaffolder->apply($scaffolder->planModule('Blog'));

        Fs::putFile($base . '/modules/Blog/src/Input/ListingInput.php', $examples['stage2/modules/Blog/src/Input/ListingInput.php']);
        Fs::putFile(
            $base . '/modules/Blog/src/Controller/ArticleController.php',
            $examples['stage5/modules/Blog/src/Controller/ArticleController.php'],
        );
        Fs::putFile($base . '/modules/Blog/templates/article/show.phtml', $examples['stage5/modules/Blog/templates/article/show.phtml']);

        $bootstrap = Fs::getFile($base . '/bootstrap.php');
        $bootstrap = str_replace(
            "require __DIR__ . '/vendor/autoload.php';",
            'require ' . var_export(dirname(__DIR__) . '/vendor/autoload.php', true) . ';',
            $bootstrap,
        );
        Fs::putFile($base . '/bootstrap.php', $bootstrap);

        require_once $base . '/modules/Blog/src/Input/ListingInput.php';
        require_once $base . '/modules/Blog/src/Controller/ArticleController.php';

        /** @var App $app */
        $app = require $base . '/bootstrap.php';
        $app->boot();
        try {
            $client = TestClient::for($app);

            $client
                ->get('/blog/article')
                ->assertStatus(200)
                ->assertJson([
                    'page' => 1,
                    'items' => [
                        ['id' => 1, 'title' => 'First article'],
                    ],
                    'links' => ['first' => '/blog/article/show/1'],
                ]);
            $client->get('/blog/article/show/1')->assertStatus(200)->assertJson(['id' => 1, 'title' => 'Article 1']);
            $client->get('/blog/article/show/nope')->assertStatus(404);
            $client->get('/blog/article?page=foo')->assertStatus(400);
            $client->get('/blog/article?page=0')->assertStatus(422);
            $client
                ->get('/blog/article/page/1')
                ->assertStatus(200)
                ->assertHeader('Content-Type', 'text/html')
                ->assertBody("<h1>Article 1</h1>\n<p>Article #1</p>\n");
        } finally {
            $app->shutdown();
        }
    }

    public function testGuideDistinguishesTheTestingPaths(): void
    {
        $guide = Fs::getFile(__DIR__ . '/../docs/first-feature.md');

        $this->assertStringContainsString('consumer-proof/prove.php', $guide);
        $this->assertStringContainsString('lekoala/kaly-tests', $guide);
        $this->assertStringContainsString('PHPUnit', $guide);
        $this->assertStringNotContainsString('exit(', $guide);
    }

    /**
     * @return array<string,string>
     */
    private static function examples(): array
    {
        $guide = Fs::getFile(__DIR__ . '/../docs/first-feature.md');
        preg_match_all('/<!-- example: ([^ ]+) -->\s*```php\n(.*?)```/s', $guide, $matches, PREG_SET_ORDER);

        $examples = [];
        foreach ($matches as $match) {
            $examples[$match[1]] = $match[2];
        }

        self::assertNotEmpty($examples);

        return $examples;
    }
}
