<?php

namespace Maize\BlobStorage;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Arr;
use League\Flysystem\Filesystem;
use League\Flysystem\PathPrefixing\PathPrefixedAdapter;
use League\Flysystem\ReadOnly\ReadOnlyFilesystemAdapter;
use Maize\BlobStorage\Credentials\Credentials;
use Maize\BlobStorage\Credentials\EntraIdCredentials;
use Maize\BlobStorage\Credentials\SasTokenCredentials;
use Maize\BlobStorage\Credentials\SharedKeyCredentials;
use Maize\BlobStorage\Flysystem\AzureBlobStorageAdapter;
use Maize\BlobStorage\Saloon\Connectors\BlobStorageConnector;
use Maize\BlobStorage\Saloon\Connectors\EntraIdConnector;
use Maize\BlobStorage\Services\BlobStorageClient;
use Maize\BlobStorage\Services\EntraIdTokenProvider;
use Maize\BlobStorage\Services\SharedAccessSignatureGenerator;
use Maize\BlobStorage\Services\UserDelegationKeyProvider;

/**
 * Builds "azure-blob" disks from their filesystems.php configuration.
 */
class BlobStorageDiskFactory
{
    public function __construct(
        protected readonly Application $app,
    ) {}

    /**
     * @param  array<string, mixed>  $config
     */
    public function make(array $config): AzureBlobStorageFilesystemAdapter
    {
        $blobConfig = BlobStorageConfig::fromArray($config);

        /** @var Repository $cache */
        $cache = $this->app->make('cache')->store($blobConfig->cacheStore);

        $credentials = $this->createCredentials($blobConfig, $cache);

        $client = new BlobStorageClient(
            connector: new BlobStorageConnector(
                endpoint: $blobConfig->endpoint,
                credentials: $credentials,
                connectTimeout: $blobConfig->connectTimeout,
                requestTimeout: $blobConfig->timeout,
            ),
            container: $blobConfig->container,
        );

        $signatures = new SharedAccessSignatureGenerator(
            accountName: $blobConfig->accountName,
            container: $blobConfig->container,
            sharedKey: $credentials instanceof SharedKeyCredentials ? $credentials : null,
            userDelegationKeys: $credentials instanceof EntraIdCredentials
                ? new UserDelegationKeyProvider(
                    client: $client,
                    cache: $cache,
                    cacheKeyPrefix: hash('sha256', $blobConfig->endpoint.'|'.$blobConfig->tenantId.'|'.$blobConfig->clientId),
                )
                : null,
        );

        $adapter = new AzureBlobStorageAdapter(
            client: $client,
            root: $blobConfig->root,
            uploadChunkSize: $blobConfig->uploadChunkSize,
        );

        $flysystemAdapter = $adapter;

        if ($config['read-only'] ?? false) {
            $flysystemAdapter = new ReadOnlyFilesystemAdapter($flysystemAdapter);
        }

        if (! empty($config['prefix'])) {
            $flysystemAdapter = new PathPrefixedAdapter($flysystemAdapter, $config['prefix']);
        }

        $driver = new Filesystem($flysystemAdapter, Arr::only($config, [
            'directory_visibility',
            'disable_asserts',
            'retain_visibility',
            'temporary_url',
            'url',
            'visibility',
        ]));

        return new AzureBlobStorageFilesystemAdapter($driver, $adapter, $config, $client, $signatures);
    }

    protected function createCredentials(BlobStorageConfig $config, Repository $cache): Credentials
    {
        return match ($config->auth) {
            BlobStorageConfig::AUTH_SHARED_KEY => new SharedKeyCredentials($config->accountName, (string) $config->accountKey),
            BlobStorageConfig::AUTH_SAS => new SasTokenCredentials((string) $config->sasToken),
            default => new EntraIdCredentials(new EntraIdTokenProvider(
                connector: new EntraIdConnector((string) $config->tenantId, $config->authorityHost),
                cache: $cache,
                tenantId: (string) $config->tenantId,
                clientId: (string) $config->clientId,
                clientSecret: (string) $config->clientSecret,
            )),
        };
    }
}
