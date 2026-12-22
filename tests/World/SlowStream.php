<?php

declare(strict_types=1);

namespace EugeneErg\Sync\Tests\World;

use Override;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/** Gives at most seven bytes at a time, or nothing at all when it is broken. */
final readonly class SlowStream implements StreamInterface
{
    public function __construct(private StreamInterface $stream, private bool $broken = false) {}

    /** @throws RuntimeException */
    #[Override]
    public function __toString(): string
    {
        throw new RuntimeException('It must be read by parts.');
    }

    #[Override]
    public function close(): void {}

    #[Override]
    public function detach(): null
    {
        return null;
    }

    #[Override]
    public function getSize(): ?int
    {
        return null;
    }

    #[Override]
    public function tell(): int
    {
        return $this->stream->tell();
    }

    #[Override]
    public function eof(): bool
    {
        return $this->stream->eof();
    }

    #[Override]
    public function isSeekable(): bool
    {
        return false;
    }

    #[Override]
    public function seek(int $offset, int $whence = SEEK_SET): void {}

    #[Override]
    public function rewind(): void {}

    #[Override]
    public function isWritable(): bool
    {
        return false;
    }

    #[Override]
    public function write(string $string): int
    {
        return 0;
    }

    #[Override]
    public function isReadable(): bool
    {
        return true;
    }

    #[Override]
    public function read(int $length): string
    {
        return $this->broken ? throw new RuntimeException('The client is gone.') : $this->stream->read(min(7, $length));
    }

    #[Override]
    public function getContents(): string
    {
        throw new RuntimeException('It must be read by parts.');
    }

    #[Override]
    public function getMetadata(?string $key = null): mixed
    {
        return null;
    }
}
