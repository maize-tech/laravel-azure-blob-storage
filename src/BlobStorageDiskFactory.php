<?php

namespace EnricoDeLazzari\BlobStorage;

use EnricoDeLazzari\BlobStorage\Credentials\Credentials;
use EnricoDeLazzari\BlobStorage\Credentials\EntraIdCredentials;
use EnricoDeLazzari\BlobStorage\Credentials\SasTokenCredentials;
use EnricoDeLazzari\BlobStorage\Credentials\SharedKeyCredentials;
use EnricoDeLazzari\BlobStorage\Flysystem\AzureBlobStorageAdapter;
use EnricoDeLazzari\BlobStorage\Saloon\Connectors\BlobStorageConnector;
use EnricoDeLazzari\BlobStorage\Saloon\Connectors\EntraIdConnector;
use EnricoDeLazzari\BlobStorage\Services\BlobStorageClient;
use EnricoDeLazzari\BlobStorage\Services\EntraIdTokenProvider;
use EnricoDeLazzari\BlobStorage\Services\SharedAccessSignatureGenerator;
use EnricoDeLazzari\BlobStorage\Services\UserDelegationKeyProvider;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Arr;
use League\Flysystem\Filesystem;
use League\Flysystem\PathPrefixing\PathPrefixedAdapter;
use League\Flysystem\ReadOnly\ReadOnlyFilesystemAdapter;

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
