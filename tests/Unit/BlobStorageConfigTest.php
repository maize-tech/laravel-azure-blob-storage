<?php

use EnricoDeLazzari\BlobStorage\BlobStorageConfig;
use EnricoDeLazzari\BlobStorage\Exceptions\InvalidConfiguration;

it('detects shared key auth and builds the default endpoint', function () {
    $config = BlobStorageConfig::fromArray([
        'account' => 'myaccount',
        'key' => 'a2V5',
        'container' => 'files',
        'root' => '/uploads/',
    ]);

    expect($config)
        ->auth->toBe(BlobStorageConfig::AUTH_SHARED_KEY)
        ->endpoint->toBe('https://myaccount.blob.core.windows.net')
        ->root->toBe('uploads');
});

it('detects Entra ID auth', function () {
    $config = BlobStorageConfig::fromArray([
        'account' => 'myaccount',
        'container' => 'files',
        'tenant_id' => 'tenant',
        'client_id' => 'client',
        'client_secret' => 'secret',
    ]);

    expect($config->auth)->toBe(BlobStorageConfig::AUTH_ENTRA_ID);
});

it('detects SAS auth', function () {
    $config = BlobStorageConfig::fromArray([
        'account' => 'myaccount',
        'container' => 'files',
        'sas_token' => 'sv=2022-11-02&sig=abc',
    ]);

    expect($config->auth)->toBe(BlobStorageConfig::AUTH_SAS);
});

it('reads a connection string', function () {
    $config = BlobStorageConfig::fromArray([
        'connection_string' => 'DefaultEndpointsProtocol=https;AccountName=myaccount;AccountKey=a2V5==;EndpointSuffix=core.chinacloudapi.cn',
        'container' => 'files',
    ]);

    expect($config)
        ->accountName->toBe('myaccount')
        ->accountKey->toBe('a2V5==')
        ->auth->toBe(BlobStorageConfig::AUTH_SHARED_KEY)
        ->endpoint->toBe('https://myaccount.blob.core.chinacloudapi.cn');
});

it('derives the account name from a path-style endpoint', function () {
    $config = BlobStorageConfig::fromArray([
        'endpoint' => 'http://127.0.0.1:10000/devstoreaccount1/',
        'key' => 'a2V5',
        'container' => 'files',
    ]);

    expect($config)
        ->accountName->toBe('devstoreaccount1')
        ->endpoint->toBe('http://127.0.0.1:10000/devstoreaccount1');
});

it('fails without credentials', function () {
    BlobStorageConfig::fromArray(['account' => 'myaccount', 'container' => 'files']);
})->throws(InvalidConfiguration::class, 'No credentials configured');

it('fails without a container', function () {
    BlobStorageConfig::fromArray(['account' => 'myaccount', 'key' => 'a2V5']);
})->throws(InvalidConfiguration::class, '[container]');

it('fails with incomplete Entra ID credentials', function () {
    BlobStorageConfig::fromArray([
        'account' => 'myaccount',
        'container' => 'files',
        'tenant_id' => 'tenant',
        'client_id' => 'client',
    ]);
})->throws(InvalidConfiguration::class, '[client_secret]');

it('rejects unknown auth', function () {
    BlobStorageConfig::fromArray([
        'account' => 'myaccount',
        'container' => 'files',
        'key' => 'a2V5',
        'auth' => 'magic',
    ]);
})->throws(InvalidConfiguration::class, 'Unsupported');
