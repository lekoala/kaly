<?php

declare(strict_types=1);

namespace Kaly\Http\Middleware;

use JsonException;
use Kaly\Http\Exception\BadRequestException;
use Kaly\Http\MediaType;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use stdClass;

/**
 * Decodes a JSON request body into the request's parsed body.
 *
 * PSR-7 leaves the parsed body to the server, and a SAPI only parses form
 * bodies. Run this middleware after routing, so a JSON body can never turn a
 * 404 or a 405 into a 400: the route's existence and method are decided first,
 * the representation second. It only acts on JSON media types, leaves an
 * already parsed body untouched, and keeps the request body readable.
 *
 * A seekable stream is rewound before and after reading. A non-seekable body
 * cannot be restored in place, so it is buffered into a new stream through the
 * PSR-17 factory; without a factory the middleware refuses the request before
 * consuming anything rather than silently breaking the raw body.
 *
 * A scalar or null JSON document cannot be a parsed body and is a 400. Arrays
 * are accepted by default; an operation whose schema is an object disables them
 * explicitly. This option only applies to bodies the middleware decodes itself:
 * an already parsed body has already passed another parser and is left alone.
 *
 * Opt-in, disabled by default: an application that only receives HTML forms
 * never pays for it. Content-Type policy (which media types an operation
 * accepts) stays the application's decision.
 */
final readonly class JsonBodyParser implements MiddlewareInterface
{
    /**
     * @var list<string>
     */
    private const METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    public function __construct(
        private bool $allowArrays = true,
        private ?StreamFactoryInterface $streams = null,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($request->getParsedBody() !== null || !$this->isJson($request)) {
            return $handler->handle($request);
        }

        $stream = $request->getBody();
        $streams = null;
        if ($stream->isSeekable()) {
            $stream->rewind();
        } else {
            $streams = $this->streams ?? throw new LogicException(
                'JsonBodyParser requires a PSR-17 stream factory to parse a non-seekable request body',
            );
        }

        $raw = $stream->getContents();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        $request = $request->withParsedBody($this->parse($raw));
        if ($streams !== null) {
            $request = $request->withBody($streams->createStream($raw));
        }

        return $handler->handle($request);
    }

    /**
     * @return array<array-key,mixed>
     */
    private function parse(string $raw): array
    {
        if (trim($raw) === '') {
            throw new BadRequestException('The JSON request body is empty');
        }

        try {
            // Objects stay stdClass for one step: an empty JSON object and an
            // empty JSON array both decode to [] with associative decoding,
            // and an operation that requires an object must tell them apart.
            $decoded = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new BadRequestException('The request body is not valid JSON', $exception);
        }

        if ($decoded instanceof stdClass) {
            /** @var array<array-key,mixed> $parsed */
            $parsed = $this->normalize($decoded);

            return $parsed;
        }

        if (is_array($decoded)) {
            if (!$this->allowArrays) {
                throw new BadRequestException('The JSON request body must be an object');
            }

            /** @var array<array-key,mixed> $parsed */
            $parsed = $this->normalize($decoded);

            return $parsed;
        }

        throw new BadRequestException('The JSON request body must be an object or an array');
    }

    /**
     * Convert nested objects to associative arrays while the top-level document
     * keeps its object/array distinction long enough to apply the policy.
     */
    private function normalize(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            $value = get_object_vars($value);
        }

        if (!is_array($value)) {
            return $value;
        }

        $normalized = [];
        foreach ($value as $key => $item) {
            $normalized[$key] = $this->normalize($item);
        }

        return $normalized;
    }

    private function isJson(ServerRequestInterface $request): bool
    {
        if (!in_array(strtoupper($request->getMethod()), self::METHODS, true)) {
            return false;
        }

        $mediaType = MediaType::parse($request->getHeaderLine('Content-Type'));

        return (
            $mediaType !== null
            && $mediaType->type === 'application'
            && ($mediaType->subtype === 'json' || str_ends_with($mediaType->subtype, '+json'))
        );
    }
}
