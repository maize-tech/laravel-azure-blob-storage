<?php

namespace EnricoDeLazzari\BlobStorage\Data;

use DateTimeImmutable;
use SimpleXMLElement;

/**
 * An entry returned by the List Blobs operation: either a blob or a virtual directory (prefix).
 */
final readonly class BlobItem
{
    public function __construct(
        public string $name,
        public bool $isPrefix,
        public ?int $contentLength = null,
        public ?string $contentType = null,
        public ?DateTimeImmutable $lastModified = null,
        public ?string $contentMd5 = null,
    ) {}

    public static function blobFromXml(SimpleXMLElement $blob): self
    {
        $properties = $blob->Properties;

        $lastModified = (string) ($properties->{'Last-Modified'} ?? '');
        $contentType = (string) ($properties->{'Content-Type'} ?? '');
        $contentMd5 = (string) ($properties->{'Content-MD5'} ?? '');

        return new self(
            name: (string) $blob->Name,
            isPrefix: false,
            contentLength: (int) ($properties->{'Content-Length'} ?? 0),
            contentType: $contentType !== '' ? $contentType : null,
            lastModified: $lastModified !== '' ? new DateTimeImmutable($lastModified) : null,
            contentMd5: $contentMd5 !== '' ? $contentMd5 : null,
        );
    }

    public static function prefixFromXml(SimpleXMLElement $prefix): self
    {
        return new self(name: (string) $prefix->Name, isPrefix: true);
    }
}
