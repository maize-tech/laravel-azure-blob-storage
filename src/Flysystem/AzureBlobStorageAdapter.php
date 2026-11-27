<?php

namespace EnricoDeLazzari\BlobStorage\Flysystem;

use EnricoDeLazzari\BlobStorage\Data\BlobItem;
use EnricoDeLazzari\BlobStorage\Data\BlobProperties;
use EnricoDeLazzari\BlobStorage\Services\BlobStorageClient;
use League\Flysystem\ChecksumAlgoIsNotSupported;
use League\Flysystem\ChecksumProvider;
use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\PathPrefixer;
use League\Flysystem\StorageAttributes;
use League\Flysystem\UnableToCheckDirectoryExistence;
use League\Flysystem\UnableToCheckFileExistence;
use League\Flysystem\UnableToCopyFile;
use League\Flysystem\UnableToDeleteDirectory;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToListContents;
use League\Flysystem\UnableToMoveFile;
use League\Flysystem\UnableToProvideChecksum;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use League\Flysystem\UnableToSetVisibility;
use League\Flysystem\UnableToWriteFile;
use League\MimeTypeDetection\FinfoMimeTypeDetector;
use League\MimeTypeDetection\MimeTypeDetector;
use Throwable;

/**
 * Flysystem v3 adapter for Azure Blob Storage (block blobs in a single container).
 *
 * Azure Blob Storage has a flat namespace: directories are virtual and derived
 * from the "/" separator in blob names, so creating a directory is a no-op.
 */
class AzureBlobStorageAdapter implements ChecksumProvider, FilesystemAdapter
{
    /**
     * Flysystem/Laravel write options mapped to the blob property headers.
     */
    protected const array PROPERTY_OPTIONS = [
        'x-ms-blob-cache-control' => ['cache_control', 'CacheControl'],
        'x-ms-blob-content-disposition' => ['content_disposition', 'ContentDisposition'],
        'x-ms-blob-content-encoding' => ['content_encoding', 'ContentEncoding'],
        'x-ms-blob-content-language' => ['content_language', 'ContentLanguage'],
    ];

    protected PathPrefixer $prefixer;

    protected MimeTypeDetector $mimeTypeDetector;

    public function __construct(
        protected readonly BlobStorageClient $client,
        string $root = '',
        protected readonly int $uploadChunkSize = 8 * 1024 * 1024,
        ?MimeTypeDetector $mimeTypeDetector = null,
    ) {
        $this->prefixer = new PathPrefixer($root);
        $this->mimeTypeDetector = $mimeTypeDetector ?? new FinfoMimeTypeDetector;
    }

    public function getClient(): BlobStorageClient
    {
        return $this->client;
    }

    public function fileExists(string $path): bool
    {
        try {
            return $this->client->blobExists($this->prefixer->prefixPath($path));
        } catch (Throwable $e) {
            throw UnableToCheckFileExistence::forLocation($path, $e);
        }
    }

    public function directoryExists(string $path): bool
    {
        try {
            foreach ($this->client->listBlobs($this->directoryPrefix($path), '/', 1) as $item) {
                return true;
            }

            return false;
        } catch (Throwable $e) {
            throw UnableToCheckDirectoryExistence::forLocation($path, $e);
        }
    }

    public function write(string $path, string $contents, Config $config): void
    {
        try {
            $this->client->putBlob(
                $this->prefixer->prefixPath($path),
                $contents,
                $this->headers($path, $config, $contents),
            );
        } catch (Throwable $e) {
            throw UnableToWriteFile::atLocation($path, $e->getMessage(), $e);
        }
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        try {
            $this->client->uploadStream(
                $this->prefixer->prefixPath($path),
                $contents,
                $this->uploadChunkSize,
                $this->headers($path, $config),
            );
        } catch (Throwable $e) {
            throw UnableToWriteFile::atLocation($path, $e->getMessage(), $e);
        }
    }

    public function read(string $path): string
    {
        try {
            return $this->client->getBlob($this->prefixer->prefixPath($path));
        } catch (Throwable $e) {
            throw UnableToReadFile::fromLocation($path, $e->getMessage(), $e);
        }
    }

    public function readStream(string $path)
    {
        try {
            return $this->client->getBlobStream($this->prefixer->prefixPath($path));
        } catch (Throwable $e) {
            throw UnableToReadFile::fromLocation($path, $e->getMessage(), $e);
        }
    }

    public function delete(string $path): void
    {
        try {
            $this->client->deleteBlob($this->prefixer->prefixPath($path));
        } catch (Throwable $e) {
            throw UnableToDeleteFile::atLocation($path, $e->getMessage(), $e);
        }
    }

    public function deleteDirectory(string $path): void
    {
        try {
            foreach ($this->client->listBlobs($this->directoryPrefix($path)) as $item) {
                $this->client->deleteBlob($item->name);
            }
        } catch (Throwable $e) {
            throw UnableToDeleteDirectory::atLocation($path, $e->getMessage(), $e);
        }
    }

    public function createDirectory(string $path, Config $config): void
    {
        // Directories are virtual in Azure Blob Storage: nothing to create.
    }

    public function setVisibility(string $path, string $visibility): void
    {
        throw UnableToSetVisibility::atLocation(
            $path,
            'Azure Blob Storage does not support per-blob visibility: access is configured on the container.'
        );
    }

    public function visibility(string $path): FileAttributes
    {
        throw UnableToRetrieveMetadata::visibility(
            $path,
            'Azure Blob Storage does not support per-blob visibility: access is configured on the container.'
        );
    }

    public function mimeType(string $path): FileAttributes
    {
        $attributes = $this->fetchFileAttributes($path, FileAttributes::ATTRIBUTE_MIME_TYPE);

        if ($attributes->mimeType() === null) {
            throw UnableToRetrieveMetadata::mimeType($path);
        }

        return $attributes;
    }

    public function lastModified(string $path): FileAttributes
    {
        $attributes = $this->fetchFileAttributes($path, FileAttributes::ATTRIBUTE_LAST_MODIFIED);

        if ($attributes->lastModified() === null) {
            throw UnableToRetrieveMetadata::lastModified($path);
        }

        return $attributes;
    }

    public function fileSize(string $path): FileAttributes
    {
        $attributes = $this->fetchFileAttributes($path, FileAttributes::ATTRIBUTE_FILE_SIZE);

        if ($attributes->fileSize() === null) {
            throw UnableToRetrieveMetadata::fileSize($path);
        }

        return $attributes;
    }

    public function listContents(string $path, bool $deep): iterable
    {
        try {
            $prefix = $this->directoryPrefix($path);
            $seenDirectories = [];

            foreach ($this->client->listBlobs($prefix, $deep ? null : '/') as $item) {
                if ($deep) {
                    // A flat listing has no directory entries: infer them from the blob names.
                    foreach ($this->inferDirectories($prefix, $item->name) as $directory) {
                        if (! isset($seenDirectories[$directory])) {
                            $seenDirectories[$directory] = true;

                            yield new DirectoryAttributes($this->prefixer->stripDirectoryPrefix($directory));
                        }
                    }
                }

                yield $this->toStorageAttributes($item);
            }
        } catch (Throwable $e) {
            throw UnableToListContents::atLocation($path, $deep, $e);
        }
    }

    public function move(string $source, string $destination, Config $config): void
    {
        if ($source === $destination) {
            return;
        }

        try {
            $this->client->copyBlob($this->prefixer->prefixPath($source), $this->prefixer->prefixPath($destination));
            $this->client->deleteBlob($this->prefixer->prefixPath($source));
        } catch (Throwable $e) {
            throw UnableToMoveFile::fromLocationTo($source, $destination, $e);
        }
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        try {
            $this->client->copyBlob($this->prefixer->prefixPath($source), $this->prefixer->prefixPath($destination));
        } catch (Throwable $e) {
            throw UnableToCopyFile::fromLocationTo($source, $destination, $e);
        }
    }

    public function checksum(string $path, Config $config): string
    {
        $algorithm = $config->get('checksum_algo', 'md5');

        if ($algorithm !== 'md5') {
            throw new ChecksumAlgoIsNotSupported;
        }

        try {
            $properties = $this->client->getBlobProperties($this->prefixer->prefixPath($path));
        } catch (Throwable $e) {
            throw new UnableToProvideChecksum($e->getMessage(), $path, $e);
        }

        if ($properties?->contentMd5 !== null) {
            return bin2hex((string) base64_decode($properties->contentMd5, true));
        }

        // Blobs uploaded in blocks have no Content-MD5: compute it from the content.
        try {
            $context = hash_init('md5');
            hash_update_stream($context, $this->readStream($path));

            return hash_final($context);
        } catch (Throwable $e) {
            throw new UnableToProvideChecksum($e->getMessage(), $path, $e);
        }
    }

    protected function fetchFileAttributes(string $path, string $type): FileAttributes
    {
        try {
            $properties = $this->client->getBlobProperties($this->prefixer->prefixPath($path));
        } catch (Throwable $e) {
            throw UnableToRetrieveMetadata::create($path, $type, $e->getMessage(), $e);
        }

        if ($properties === null) {
            throw UnableToRetrieveMetadata::create($path, $type, 'The blob does not exist.');
        }

        return $this->toFileAttributes($path, $properties);
    }

    protected function toFileAttributes(string $path, BlobProperties $properties): FileAttributes
    {
        return new FileAttributes(
            path: $path,
            fileSize: $properties->contentLength,
            lastModified: $properties->lastModified?->getTimestamp(),
            mimeType: $properties->contentType,
            extraMetadata: array_filter([
                'etag' => $properties->etag,
                'content_md5' => $properties->contentMd5,
                'metadata' => $properties->metadata ?: null,
            ]),
        );
    }

    protected function toStorageAttributes(BlobItem $item): StorageAttributes
    {
        $path = $this->prefixer->stripPrefix($item->name);

        if ($item->isPrefix) {
            return new DirectoryAttributes(rtrim($path, '/'));
        }

        return new FileAttributes(
            path: $path,
            fileSize: $item->contentLength,
            lastModified: $item->lastModified?->getTimestamp(),
            mimeType: $item->contentType,
        );
    }

    /**
     * Build the Put Blob / Put Block List headers (blob properties and metadata) from the write config.
     *
     * @return array<string, string>
     */
    protected function headers(string $path, Config $config, ?string $contents = null): array
    {
        $mimeType = $config->get('mimetype') ?? $config->get('ContentType')
            ?? ($contents !== null
                ? $this->mimeTypeDetector->detectMimeType($path, $contents)
                : $this->mimeTypeDetector->detectMimeTypeFromPath($path));

        $headers = ['x-ms-blob-content-type' => $mimeType ?? 'application/octet-stream'];

        foreach (self::PROPERTY_OPTIONS as $header => $keys) {
            foreach ($keys as $key) {
                if (($value = $config->get($key)) !== null) {
                    $headers[$header] = (string) $value;
                }
            }
        }

        foreach ((array) ($config->get('metadata') ?? $config->get('Metadata') ?? []) as $name => $value) {
            $headers['x-ms-meta-'.$name] = (string) $value;
        }

        return $headers;
    }

    /**
     * The virtual directories between the listing prefix and the blob, e.g.
     * prefix "a/" and blob "a/b/c/file.txt" give "a/b" and "a/b/c".
     *
     * @return list<string>
     */
    protected function inferDirectories(string $prefix, string $blobName): array
    {
        $segments = explode('/', substr($blobName, strlen($prefix)));
        array_pop($segments);

        $directories = [];
        $current = rtrim($prefix, '/');

        foreach ($segments as $segment) {
            $current = $current === '' ? $segment : "{$current}/{$segment}";
            $directories[] = $current;
        }

        return $directories;
    }

    protected function directoryPrefix(string $path): string
    {
        $prefix = $this->prefixer->prefixDirectoryPath($path);

        return $prefix === '/' ? '' : $prefix;
    }
}
