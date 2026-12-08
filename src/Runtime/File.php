<?php

declare(strict_types=1);

namespace Sevj\HubSpot\Runtime;

use Psr\Http\Message\StreamInterface;

/**
 * A file to send in a multipart request (file uploads, CRM imports, HubDB imports...).
 */
final class File
{
    /** @param string|resource|StreamInterface $contents */
    private function __construct(
        private readonly mixed $contents,
        public readonly string $filename,
        public readonly string $contentType,
    ) {
    }

    public static function fromPath(string $path, ?string $filename = null, ?string $contentType = null): self
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new \InvalidArgumentException("Cannot read file {$path}");
        }

        return new self(['path' => $path], $filename ?? basename($path), $contentType ?? (mime_content_type($path) ?: 'application/octet-stream'));
    }

    public static function fromString(string $contents, string $filename, string $contentType = 'application/octet-stream'): self
    {
        return new self($contents, $filename, $contentType);
    }

    /** @param resource|StreamInterface $stream */
    public static function fromStream(mixed $stream, string $filename, string $contentType = 'application/octet-stream'): self
    {
        if (!$stream instanceof StreamInterface && !is_resource($stream)) {
            throw new \InvalidArgumentException('Expected a resource or a PSR-7 stream');
        }

        return new self($stream, $filename, $contentType);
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
        $source = is_array($contents) ? fopen($contents['path'], 'rb') : $contents;
        stream_copy_to_stream($source, $target);
        if (is_array($contents)) {
            fclose($source);
        }
    }
}
