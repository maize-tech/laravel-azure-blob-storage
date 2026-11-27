<?php

namespace EnricoDeLazzari\BlobStorage;

use EnricoDeLazzari\BlobStorage\Services\BlobStorageClient;
use EnricoDeLazzari\BlobStorage\Services\SharedAccessSignatureGenerator;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Traits\Conditionable;
use League\Flysystem\FilesystemAdapter as FlysystemAdapter;
use League\Flysystem\FilesystemOperator;
use RuntimeException;

/**
 * Laravel disk for Azure Blob Storage, adding public, temporary (SAS) and
 * temporary upload URLs on top of the generic filesystem adapter.
 */
class AzureBlobStorageFilesystemAdapter extends FilesystemAdapter
{
    use Conditionable;

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        FilesystemOperator $driver,
        FlysystemAdapter $adapter,
        array $config,
        protected BlobStorageClient $client,
        protected SharedAccessSignatureGenerator $signatures,
    ) {
        $config['directory_separator'] = '/';

        parent::__construct($driver, $adapter, $config);
    }

    /**
     * Get the URL for the file at the given path.
     *
     * @param  string  $path
     * @return string
     */
    public function url($path)
    {
        if (isset($this->config['url'])) {
            return $this->concatPathToUrl($this->config['url'], $this->prefixer->prefixPath($path));
        }

        return $this->client->blobUrl($this->prefixer->prefixPath($path));
    }

    /**
     * Temporary URLs need credentials able to sign a SAS (account key or Entra ID).
     *
     * @return bool
     */
    public function providesTemporaryUrls()
    {
        return $this->signatures->canSign();
    }

    /**
     * @return bool
     */
    public function providesTemporaryUploadUrls()
    {
        return $this->signatures->canSign();
    }

    /**
     * Get a temporary (read-only SAS) URL for the file at the given path.
     *
     * @param  string  $path
     * @param  \DateTimeInterface  $expiration
     * @param  array<string, mixed>  $options
     * @return string
     */
    public function temporaryUrl($path, $expiration, array $options = [])
    {
        if (isset($this->temporaryUrlCallback)) {
            return $this->temporaryUrlCallback->bindTo($this, static::class)($path, $expiration, $options);
        }

        return $this->signedUrl($path, 'r', $expiration, $options);
    }

    /**
     * Get a temporary upload URL (create + write SAS) for the file at the given path.
     *
     * The client must send a PUT request with the returned headers.
     *
     * @param  string  $path
     * @param  \DateTimeInterface  $expiration
     * @param  array<string, mixed>  $options
     * @return array{url: string, headers: array<string, string>}
     */
    public function temporaryUploadUrl($path, $expiration, array $options = [])
    {
        if (isset($this->temporaryUploadUrlCallback)) {
            return $this->temporaryUploadUrlCallback->bindTo($this, static::class)($path, $expiration, $options);
        }

        return [
            'url' => $this->signedUrl($path, 'cw', $expiration, $options),
            'headers' => ['x-ms-blob-type' => 'BlockBlob'],
        ];
    }

    public function getClient(): BlobStorageClient
    {
        return $this->client;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    protected function signedUrl(string $path, string $permissions, \DateTimeInterface $expiration, array $options): string
    {
        if (! $this->signatures->canSign()) {
            throw new RuntimeException(
                'This Azure Blob Storage disk cannot create temporary URLs: configure an account key or Microsoft Entra ID credentials.'
            );
        }

        $blob = $this->prefixer->prefixPath($path);

        $uri = new Uri($this->client->blobUrl($blob).'?'.$this->signatures->forBlob($blob, $permissions, $expiration, $options));

        if (isset($this->config['temporary_url'])) {
            $uri = $this->replaceBaseUrl($uri, $this->config['temporary_url']);
        }

        return (string) $uri;
    }
}
