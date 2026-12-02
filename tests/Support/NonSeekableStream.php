<?php

declare(strict_types=1);

namespace Kaly\Tests\Support;

use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * A readable body whose cursor cannot be moved, like a socket or php://input
 * on some SAPIs. It exists to test the parser's buffering contract.
 */
final class NonSeekableStream implements StreamInterface
{
    private int $position = 0;

    public function __construct(
        private readonly string $content,
    ) {}

    public function __toString(): string
    {
        $this->position = strlen($this->content);

        return $this->content;
    }

    public function close(): void {}

    public function detach()
    {
        return null;
    }

    public function getSize(): int
    {
        return strlen($this->content);
    }

    public function tell(): int
    {
        return $this->position;
    }

    public function eof(): bool
    {
        return $this->position >= strlen($this->content);
    }

    public function isSeekable(): bool
    {
        return false;
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        throw new RuntimeException('This stream is not seekable');
    }

    public function rewind(): void
    {
        throw new RuntimeException('This stream is not seekable');
    }

    public function isWritable(): bool
    {
        return false;
    }

    public function write(string $string): int
    {
        throw new RuntimeException('This stream is not writable');
    }

    public function isReadable(): bool
    {
        return true;
    }

    public function read(int $length): string
    {
        if ($length < 0) {
            throw new RuntimeException('Length must not be negative');
        }

        $chunk = substr($this->content, $this->position, $length);
        $this->position += strlen($chunk);

        return $chunk;
    }

    public function getContents(): string
    {
        $remainder = substr($this->content, $this->position);
        $this->position = strlen($this->content);

        return $remainder;
    }

    public function getMetadata(?string $key = null): mixed
    {
        return $key === null ? [] : null;
    }
}
