<?php

declare(strict_types=1);

namespace Kaly\Tests;

use Kaly\Http\Exception\BadRequestException;
use Kaly\Http\Middleware\JsonBodyParser;
use Kaly\Tests\Support\NonSeekableStream;
use LogicException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

class JsonBodyParserTest extends TestCase
{
    private ?ServerRequestInterface $seen = null;

    private function handler(): RequestHandlerInterface
    {
        return new class($this) implements RequestHandlerInterface {
            public function __construct(
                private JsonBodyParserTest $test,
            ) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->test->record($request);

                return new Response(200, [], 'ok');
            }
        };
    }

    public function record(ServerRequestInterface $request): void
    {
        $this->seen = $request;
    }

    private function request(string $body, string $type = 'application/json', string $method = 'POST'): ServerRequestInterface
    {
        return (new ServerRequest($method, '/items'))
            ->withHeader('Content-Type', $type)
            ->withBody(Stream::create($body));
    }

    public function testAnObjectBecomesTheParsedBody(): void
    {
        (new JsonBodyParser())->process($this->request('{"name":"Ada","tags":["a","b"]}'), $this->handler());

        $this->assertNotNull($this->seen);
        $this->assertSame(['name' => 'Ada', 'tags' => ['a', 'b']], $this->seen->getParsedBody());
    }

    public function testAStructuredSuffixIsJSON(): void
    {
        (new JsonBodyParser())->process($this->request('{"name":"Ada"}', 'application/vnd.api+json'), $this->handler());

        $this->assertNotNull($this->seen);
        $this->assertSame(['name' => 'Ada'], $this->seen->getParsedBody());
    }

    public function testTheRawStreamStaysReadable(): void
    {
        $request = $this->request('{"name":"Ada"}');
        (new JsonBodyParser())->process($request, $this->handler());

        $this->assertSame('{"name":"Ada"}', (string) $request->getBody());
    }

    public function testTheCursorIsRewoundBeforeParsing(): void
    {
        $stream = Stream::create('   {"name":"Ada"}');
        $stream->seek(3);
        $request = $this->request('unused')->withBody($stream);

        (new JsonBodyParser())->process($request, $this->handler());

        $this->assertNotNull($this->seen);
        $this->assertSame(['name' => 'Ada'], $this->seen->getParsedBody());
        $this->assertSame(0, $stream->tell());
    }

    public function testANonSeekableBodyIsBufferedThroughTheFactory(): void
    {
        $request = $this->request('unused')->withBody(new NonSeekableStream('{"name":"Ada"}'));

        (new JsonBodyParser(streams: new Psr17Factory()))->process($request, $this->handler());

        $this->assertNotNull($this->seen);
        $this->assertSame(['name' => 'Ada'], $this->seen->getParsedBody());
        $this->assertSame('{"name":"Ada"}', (string) $this->seen->getBody());
    }

    public function testANonSeekableBodyIsRefusedWithoutAFactory(): void
    {
        $original = new NonSeekableStream('{"name":"Ada"}');
        $request = $this->request('unused')->withBody($original);

        try {
            (new JsonBodyParser())->process($request, $this->handler());
            $this->fail('A non-seekable body must not be consumed silently');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('stream factory', $exception->getMessage());
            $this->assertSame(0, $original->tell());
        }
    }

    public function testANonJSONBodyIsUntouched(): void
    {
        $request = $this->request('name=Ada', 'application/x-www-form-urlencoded');
        (new JsonBodyParser())->process($request, $this->handler());

        $this->assertNotNull($this->seen);
        $this->assertNull($this->seen->getParsedBody());
    }

    public function testAnAlreadyParsedBodyWins(): void
    {
        $request = $this->request('{"name":"Ada"}')->withParsedBody(['name' => 'Grace']);
        (new JsonBodyParser())->process($request, $this->handler());

        $this->assertNotNull($this->seen);
        $this->assertSame(['name' => 'Grace'], $this->seen->getParsedBody());
    }

    public function testAReadRequestIsNotParsed(): void
    {
        (new JsonBodyParser())->process($this->request('{"name":"Ada"}', method: 'GET'), $this->handler());

        $this->assertNotNull($this->seen);
        $this->assertNull($this->seen->getParsedBody());
    }

    public function testAnEmptyJSONObjectIsAcceptedEvenWhenArraysAreRefused(): void
    {
        (new JsonBodyParser(allowArrays: false))->process($this->request('{}'), $this->handler());

        $this->assertNotNull($this->seen);
        $this->assertSame([], $this->seen->getParsedBody());
    }

    public function testAnEmptyJSONArrayCanBeRefused(): void
    {
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('must be an object');

        (new JsonBodyParser(allowArrays: false))->process($this->request('[]'), $this->handler());
    }

    public function testArraysAreAcceptedByDefault(): void
    {
        (new JsonBodyParser())->process($this->request('[{"name":"Ada"}]'), $this->handler());

        $this->assertNotNull($this->seen);
        $this->assertSame([['name' => 'Ada']], $this->seen->getParsedBody());
    }

    public function testMalformedJSONIsABadRequest(): void
    {
        try {
            (new JsonBodyParser())->process($this->request('{"name":'), $this->handler());
            $this->fail('Malformed JSON must be refused');
        } catch (BadRequestException $exception) {
            $this->assertSame('The request body is not valid JSON', $exception->getMessage());
            $this->assertInstanceOf(\JsonException::class, $exception->getPrevious());
        }
    }

    public function testAnEmptyBodyIsABadRequest(): void
    {
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('empty');

        (new JsonBodyParser())->process($this->request(''), $this->handler());
    }

    /**
     * @return array<string,list<string>>
     */
    public static function scalarBodies(): array
    {
        return [
            'string' => ['"hello"'],
            'number' => ['42'],
            'null' => ['null'],
            'boolean' => ['true'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('scalarBodies')]
    public function testAScalarIsNotAParsedBody(string $body): void
    {
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('object or an array');

        (new JsonBodyParser())->process($this->request($body), $this->handler());
    }
}
