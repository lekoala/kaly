<?php

declare(strict_types=1);

namespace Kaly\Tests;

use InvalidArgumentException;
use Kaly\Core\App;
use Kaly\Core\ErrorHandler;
use Kaly\Router\TrailingSlash;
use Kaly\Test\TestClient;
use Kaly\Test\TestResponse;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * In-process functional tests: PSR-7 request in, PSR-7 response out, no
 * socket and no browser emulation.
 */
class TestClientTest extends TestCase
{
    private TestClient $client;

    protected function setUp(): void
    {
        $this->client = TestClient::for(App::create(__DIR__)->routing(TrailingSlash::Add, true)->boot());
    }

    protected function tearDown(): void
    {
        ErrorHandler::restoreDefaults();
    }

    public function testGetHappyPath(): void
    {
        $this->client->get('/test-module/alias/hello/')->assertStatus(200)->assertBody('alias-hello');
    }

    public function testPost(): void
    {
        $this->client->post('/test-module/alias/save/')->assertStatus(200)->assertBody('alias-saved');
    }

    public function testQueryOptionsFeedTheRequest(): void
    {
        $this->client
            ->get('/test-module/input/search/', ['query' => ['q' => 'hello', 'page' => 2]])
            ->assertStatus(200)
            ->assertBody('hello:2');
    }

    public function testQueryParametersAlreadyInTheUriReachTheRequest(): void
    {
        $this->client->get('/test-module/input/search/?q=hello&page=2')->assertStatus(200)->assertBody('hello:2');
    }

    public function testCreateRequestExposesTheInitialRequest(): void
    {
        $request = $this->client->createRequest('GET', '/test-module/input/search/?q=hello&page=2');

        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/test-module/input/search/?q=hello&page=2', (string) $request->getUri());
        $this->assertSame(['q' => 'hello', 'page' => '2'], $request->getQueryParams());

        $this->client->send($request)->assertStatus(200)->assertBody('hello:2');
    }

    public function testCreateRequestPreservesTheOriginalQueryString(): void
    {
        $uri = '/test-module/input/search/?tag=a&tag=b';
        $request = $this->client->createRequest('GET', $uri);

        $this->assertSame($uri, (string) $request->getUri());
        $this->assertSame(['tag' => 'b'], $request->getQueryParams());
    }

    public function testCreateRequestMergesUriAndOptionQueryParameters(): void
    {
        $request = $this->client->createRequest('GET', '/test-module/input/search/?q=hello', ['query' => ['page' => 2]]);

        $this->assertSame(['q' => 'hello', 'page' => 2], $request->getQueryParams());
    }

    public function testSendAcceptsACallerBuiltPsr7Request(): void
    {
        $request = new ServerRequest('GET', '/test-module/alias/hello/');

        $this->client->send($request)->assertStatus(200)->assertBody('alias-hello');
    }

    public function testCreateRequestIsInitialAndMiddlewaresSeeTheTransformedOne(): void
    {
        $probe = new class implements MiddlewareInterface {
            public ?ServerRequestInterface $seen = null;

            public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
            {
                $request = $request->withHeader('X-Transformed', 'yes');
                $this->seen = $request;

                return $handler->handle($request);
            }
        };

        $app = App::create(__DIR__)->routing(TrailingSlash::Add, true);
        $app->middleware()->incoming($probe);
        $client = TestClient::for($app->boot());

        $initial = $client->createRequest('GET', '/test-module/alias/hello/');
        $this->assertFalse($initial->hasHeader('X-Transformed'));

        $client->send($initial)->assertStatus(200)->assertBody('alias-hello');

        $this->assertNotNull($probe->seen);
        $this->assertSame('yes', $probe->seen->getHeaderLine('X-Transformed'));
        $this->assertFalse($initial->hasHeader('X-Transformed'));
    }

    public function testRedirectLocation(): void
    {
        $this->client->get('/test-module/index/redirect/')->assertStatus(307)->assertLocation('/test-module');
    }

    public function testResponseFallsBackToPsr7(): void
    {
        $response = $this->client->get('/test-module/alias/hello/')->response();

        $this->assertInstanceOf(ResponseInterface::class, $response);
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testUnknownOptionFails(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown request options: history');

        $this->client->get('/', ['history' => true]);
    }

    public function testASingleBodyOptionIsAllowed(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Only one of json, form or body may be given');

        $this->client->post('/', ['json' => ['a' => 1], 'form' => ['b' => 2]]);
    }

    public function testAssertJson(): void
    {
        $response = new TestResponse(new Response(200, ['Content-Type' => 'application/json'], '{"hello":"world"}'));

        $response->assertStatus(200)->assertJson(['hello' => 'world']);
    }

    public function testAssertJsonFailsLoudlyOnInvalidJson(): void
    {
        $response = new TestResponse(new Response(200, [], 'nope'));

        $this->expectException(ExpectationFailedException::class);
        $response->assertJson(['hello' => 'world']);
    }
}
