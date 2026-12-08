<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime;

use Psr\Http\Message\StreamInterface;

/**
 * A file to send in a multipart request (file uploads, CRM imports, HubDB imports...).
 */
final class File
{
    /** @param string|resource|StreamInterface|null $contents null when reading from $path */
    private function __construct(
        private readonly mixed $contents,
        private readonly ?string $path,
        public readonly string $filename,
        public readonly string $contentType,
    ) {
    }

    public static function fromPath(string $path, ?string $filename = null, ?string $contentType = null): self
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new \InvalidArgumentException("Cannot read file {$path}");
        }

        return new self(null, $path, $filename ?? basename($path), $contentType ?? (mime_content_type($path) ?: 'application/octet-stream'));
    }

    public static function fromString(string $contents, string $filename, string $contentType = 'application/octet-stream'): self
    {
        return new self($contents, null, $filename, $contentType);
    }

    /** @param resource|StreamInterface $stream */
    public static function fromStream(mixed $stream, string $filename, string $contentType = 'application/octet-stream'): self
    {
        if (!$stream instanceof StreamInterface && !is_resource($stream)) {
            throw new \InvalidArgumentException('Expected a resource or a PSR-7 stream');
        }

        return new self($stream, null, $filename, $contentType);
    }

    /**
     * Copies the contents into $target in chunks, so large files are never fully loaded in memory.
     *
     * @param resource $target
     */
    public function writeTo(mixed $target): void
    {
        $contents = $this->contents;
        if (is_string($contents)) {
            fwrite($target, $contents);

            return;
        }
        if ($contents instanceof StreamInterface) {
            if ($contents->isSeekable()) {
                $contents->rewind();
            }
            while (!$contents->eof()) {
                fwrite($target, $contents->read(1 << 16));
            }

            return;
        }
        if ($this->path !== null) {
            $source = fopen($this->path, 'rb') ?: throw new \RuntimeException("Cannot open {$this->path}");
            stream_copy_to_stream($source, $target);
            fclose($source);

            return;
        }
        stream_copy_to_stream($contents, $target);
    }
}
