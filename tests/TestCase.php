<?php

namespace EnricoDeLazzari\BlobStorage\Tests;

use EnricoDeLazzari\BlobStorage\BlobStorageServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Saloon\Http\Faking\MockClient;

class TestCase extends Orchestra
{
    public const string AZURITE_ACCOUNT = 'devstoreaccount1';

    // Well-known, public development key of the Azurite emulator.
    public const string AZURITE_KEY = 'Eby8vdM02xNOcqFlqUwJPLlmEtlCDXJ1OUzFT50uSRZ6IFsuFq2UVErCz4I6tq/K1SZFPTOtr/KBHBeksoGMGw==';

    protected function tearDown(): void
    {
        MockClient::destroyGlobal();

        parent::tearDown();
    }

    protected function getPackageProviders($app)
    {
        return [
            BlobStorageServiceProvider::class,
        ];
    }

    public function getEnvironmentSetUp($app)
    {
        config()->set('cache.default', 'array');

        config()->set('filesystems.disks.azure', [
            'driver' => 'azure-blob',
            'account' => 'myaccount',
            'key' => base64_encode('secret-key'),
            'container' => 'files',
        ]);

        config()->set('filesystems.disks.azure-entra', [
            'driver' => 'azure-blob',
            'account' => 'myaccount',
            'container' => 'files',
            'tenant_id' => 'tenant-id',
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
        ]);

        config()->set('filesystems.disks.azure-sas', [
            'driver' => 'azure-blob',
            'account' => 'myaccount',
            'container' => 'files',
            'sas_token' => '?sv=2022-11-02&ss=b&sig=abc%2B123',
        ]);
    }
}
