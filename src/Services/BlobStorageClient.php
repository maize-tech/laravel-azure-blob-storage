<?php

namespace EnricoDeLazzari\BlobStorage\Services;

use DateTimeImmutable;
use DateTimeInterface;
use EnricoDeLazzari\BlobStorage\Credentials\SasTokenCredentials;
use EnricoDeLazzari\BlobStorage\Data\BlobItem;
use EnricoDeLazzari\BlobStorage\Data\BlobProperties;
use EnricoDeLazzari\BlobStorage\Data\UserDelegationKey;
use EnricoDeLazzari\BlobStorage\Exceptions\BlobStorageException;
use EnricoDeLazzari\BlobStorage\Exceptions\EntraIdAuthenticationException;
use EnricoDeLazzari\BlobStorage\Saloon\Connectors\BlobStorageConnector;
use EnricoDeLazzari\BlobStorage\Saloon\Requests\BlobPath;
use EnricoDeLazzari\BlobStorage\Saloon\Requests\CopyBlob;
use EnricoDeLazzari\BlobStorage\Saloon\Requests\DeleteBlob;
use EnricoDeLazzari\BlobStorage\Saloon\Requests\GetBlob;
use EnricoDeLazzari\BlobStorage\Saloon\Requests\GetBlobProperties;
use EnricoDeLazzari\BlobStorage\Saloon\Requests\GetUserDelegationKey;
use EnricoDeLazzari\BlobStorage\Saloon\Requests\ListBlobs;
use EnricoDeLazzari\BlobStorage\Saloon\Requests\PutBlob;
use EnricoDeLazzari\BlobStorage\Saloon\Requests\PutBlock;
use EnricoDeLazzari\BlobStorage\Saloon\Requests\PutBlockList;
use Generator;
use GuzzleHttp\Psr7\StreamWrapper;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Throwable;

/**
 * Thin, typed wrapper around the Azure Blob Storage REST API for a single container.
 */
class BlobStorageClient
{
    public function __construct(
        protected readonly BlobStorageConnector $connector,
        protected readonly string $container,
        protected readonly int $copyPollingTimeout = 60,
    ) {}

    public function getConnector(): BlobStorageConnector
    {
        return $this->connector;
    }

    public function getContainer(): string
    {
        return $this->container;
    }

    /**
     * The public (unsigned) URL of the given blob.
     */
    public function blobUrl(string $blob): string
    {
        return $this->connector->resolveBaseUrl().BlobPath::encode($this->container, $blob);
    }

    /**
     * Upload a block blob in a single request.
     *
     * Properties and metadata are given as x-ms-blob-* and x-ms-meta-* headers.
     *
     * @param  StreamInterface|resource|string  $contents
     * @param  array<string, string>  $headers
     */
    public function putBlob(string $blob, mixed $contents, array $headers = []): void
    {
        $this->send(new PutBlob($this->container, $blob, Utils::streamFor($contents), $headers));
    }

    /**
     * Upload a block blob reading the stream in chunks (Put Block + Put Block List),
     * so that arbitrarily large files never need to be fully loaded in memory.
     *
     * @param  resource  $stream
     * @param  array<string, string>  $headers
     */
    public function uploadStream(string $blob, $stream, int $chunkSize, array $headers = []): void
    {
        $first = $this->readChunk($stream, $chunkSize);

        if (strlen($first) < $chunkSize || feof($stream)) {
            $this->putBlob($blob, $first, $headers);

            return;
        }

        $blockIds = [];
        $chunk = $first;

        do {
            $blockId = base64_encode(sprintf('block-%08d', count($blockIds)));

            $this->send(new PutBlock($this->container, $blob, $blockId, Utils::streamFor($chunk)));

            $blockIds[] = $blockId;
            $chunk = $this->readChunk($stream, $chunkSize);
        } while ($chunk !== '');

        $this->send(new PutBlockList($this->container, $blob, $blockIds, $headers));
    }

    public function getBlob(string $blob): string
    {
        return $this->send(new GetBlob($this->container, $blob))->body();
    }

    /**
     * @return resource
     */
    public function getBlobStream(string $blob)
    {
        $stream = $this->send(new GetBlob($this->container, $blob, stream: true))->stream();

        return StreamWrapper::getResource($stream);
    }

    /**
     * Get the blob properties, or null when the blob does not exist.
     */
    public function getBlobProperties(string $blob): ?BlobProperties
    {
        try {
            return BlobProperties::fromResponse(
                $this->connector->send(new GetBlobProperties($this->container, $blob))
            );
        } catch (RequestException $e) {
            if ($e->getStatus() === 404) {
                return null;
            }

            throw BlobStorageException::fromResponse($e->getResponse(), $e);
        }
    }

    public function blobExists(string $blob): bool
    {
        return $this->getBlobProperties($blob) !== null;
    }

    /**
     * Delete a blob (and its snapshots). Returns false when the blob did not exist.
     */
    public function deleteBlob(string $blob): bool
    {
        try {
            $this->connector->send(new DeleteBlob($this->container, $blob));

            return true;
        } catch (RequestException $e) {
            if ($e->getStatus() === 404) {
                return false;
            }

            throw BlobStorageException::fromResponse($e->getResponse(), $e);
        }
    }

    /**
     * Copy a blob within the container, waiting for the server-side copy to complete.
     */
    public function copyBlob(string $source, string $destination): void
    {
        $sourceUrl = $this->blobUrl($source);
        $credentials = $this->connector->getCredentials();

        if ($credentials instanceof SasTokenCredentials) {
            $sourceUrl .= '?'.$credentials->token;
        }

        $response = $this->send(new CopyBlob($this->container, $destination, $sourceUrl));

        $status = $response->header('x-ms-copy-status');
        $status = is_array($status) ? ($status[0] ?? null) : $status;
        $deadline = time() + $this->copyPollingTimeout;

        while ($status === 'pending') {
            if (time() >= $deadline) {
                throw new BlobStorageException("Timed out waiting for the copy of [{$source}] to [{$destination}] to complete.");
            }

            usleep(500_000);

            $status = $this->getBlobProperties($destination)?->copyStatus;
        }

        if ($status !== null && $status !== 'success') {
            throw new BlobStorageException("Copy of [{$source}] to [{$destination}] ended with status [{$status}].");
        }
    }

    /**
     * List blobs and (when a delimiter is given) virtual directories, following pagination.
     *
     * @return Generator<int, BlobItem>
     */
    public function listBlobs(string $prefix = '', ?string $delimiter = null, ?int $maxResults = null): Generator
    {
        $marker = null;
        $yielded = 0;

        do {
            $xml = $this->send(new ListBlobs($this->container, $prefix, $delimiter, $marker, $maxResults))->xml();

            if ($xml === false) {
                throw new BlobStorageException('Unable to parse the List Blobs response.');
            }

            foreach ($xml->Blobs->children() as $node) {
                yield $node->getName() === 'BlobPrefix'
                    ? BlobItem::prefixFromXml($node)
                    : BlobItem::blobFromXml($node);

                $yielded++;
            }

            $marker = (string) ($xml->NextMarker ?? '');
        } while ($marker !== '' && ($maxResults === null || $yielded < $maxResults));
    }

    /**
     * Request a user delegation key (Microsoft Entra ID credentials only), used to sign user delegation SAS.
     */
    public function getUserDelegationKey(DateTimeInterface $start, DateTimeInterface $expiry): UserDelegationKey
    {
        $xml = $this->send(new GetUserDelegationKey($start, $expiry))->xml();

        if ($xml === false) {
            throw new BlobStorageException('Unable to parse the Get User Delegation Key response.');
        }

        return new UserDelegationKey(
            signedObjectId: (string) $xml->SignedOid,
            signedTenantId: (string) $xml->SignedTid,
            signedStart: new DateTimeImmutable((string) $xml->SignedStart),
            signedExpiry: new DateTimeImmutable((string) $xml->SignedExpiry),
            signedService: (string) $xml->SignedService,
            signedVersion: (string) $xml->SignedVersion,
            value: (string) $xml->Value,
        );
    }

    protected function send(Request $request): Response
    {
        try {
            return $this->connector->send($request);
        } catch (RequestException $e) {
            throw BlobStorageException::fromResponse($e->getResponse(), $e);
        } catch (BlobStorageException|EntraIdAuthenticationException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new BlobStorageException("Azure Blob Storage request failed: {$e->getMessage()}", previous: $e);
        }
    }

    /**
     * @param  resource  $stream
     */
    protected function readChunk($stream, int $size): string
    {
        $buffer = '';

        while (strlen($buffer) < $size && ! feof($stream)) {
            $data = fread($stream, $size - strlen($buffer));

            if ($data === false) {
                throw new BlobStorageException('Unable to read from the given stream.');
            }

            if ($data === '') {
                // Non-blocking streams may return empty reads before EOF.
                if (feof($stream)) {
                    break;
                }

                continue;
            }

            $buffer .= $data;
        }

        return $buffer;
    }
}
