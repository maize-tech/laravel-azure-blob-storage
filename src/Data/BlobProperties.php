<?php

namespace EnricoDeLazzari\BlobStorage\Data;

use DateTimeImmutable;
use Saloon\Http\Response;

final readonly class BlobProperties
{
    /**
     * @param  array<string, string>  $metadata
     */
    public function __construct(
        public int $contentLength,
        public ?string $contentType,
        public ?DateTimeImmutable $lastModified,
        public ?string $contentMd5 = null,
        public ?string $etag = null,
        public array $metadata = [],
        public ?string $copyStatus = null,
    ) {}

    public static function fromResponse(Response $response): self
    {
        $metadata = [];

        foreach ($response->headers()->all() as $name => $value) {
            $name = strtolower((string) $name);

            if (str_starts_with($name, 'x-ms-meta-')) {
                $metadata[substr($name, 10)] = is_array($value) ? implode(',', $value) : (string) $value;
            }
        }

        $header = function (string $name) use ($response): ?string {
            $value = $response->header($name);
            $value = is_array($value) ? ($value[0] ?? null) : $value;

            return $value === null || $value === '' ? null : (string) $value;
        };

        $lastModified = $header('Last-Modified');

        return new self(
            contentLength: (int) ($header('Content-Length') ?? 0),
            contentType: $header('Content-Type'),
            lastModified: $lastModified ? new DateTimeImmutable($lastModified) : null,
            contentMd5: $header('Content-MD5'),
            etag: $header('ETag'),
            metadata: $metadata,
            copyStatus: $header('x-ms-copy-status'),
        );
    }
}
