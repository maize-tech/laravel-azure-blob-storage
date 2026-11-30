# Laravel Azure Blob Storage

[![Latest Version on Packagist](https://img.shields.io/packagist/v/maize-tech/laravel-azure-blob-storage.svg?style=flat-square)](https://packagist.org/packages/maize-tech/laravel-azure-blob-storage)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/maize-tech/laravel-azure-blob-storage/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/maize-tech/laravel-azure-blob-storage/actions?query=workflow%3Arun-tests+branch%3Amain)
[![GitHub Code Style Action Status](https://img.shields.io/github/actions/workflow/status/maize-tech/laravel-azure-blob-storage/fix-php-code-style-issues.yml?branch=main&label=code%20style&style=flat-square)](https://github.com/maize-tech/laravel-azure-blob-storage/actions?query=workflow%3A"Fix+PHP+code+style+issues"+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/dt/maize-tech/laravel-azure-blob-storage.svg?style=flat-square)](https://packagist.org/packages/maize-tech/laravel-azure-blob-storage)

A Laravel filesystem driver for **Azure Blob Storage**. Use an Azure container exactly like an S3 bucket, through the `Storage` facade.

The package talks to the [Blob Storage REST API](https://learn.microsoft.com/rest/api/storageservices/blob-service-rest-api) directly through [Saloon](https://docs.saloon.dev). It does not depend on the retired `microsoft/azure-storage-*` PHP SDK.

| AWS S3 | Azure Blob Storage |
|---|---|
| Bucket | Container (inside a Storage Account) |
| Object | Blob |
| Access key / secret | Account key, SAS token or Microsoft Entra ID app |
| Presigned URL | SAS URL |

## Features

- Laravel `Storage` disk (`azure-blob` driver) built on Flysystem v3.
- Three ways to authenticate:
  - **Shared Key**: storage account name and access key, or a connection string.
  - **SAS token**: a pre-generated Shared Access Signature.
  - **Microsoft Entra ID**: an App Registration with tenant id, client id and client secret, using the OAuth 2.0 client credentials flow. Tokens are cached automatically.
- `url()`, `temporaryUrl()` and `temporaryUploadUrl()`:
  - With an account key they are signed as a service SAS.
  - With Entra ID they are signed as a user delegation SAS. The delegation key is cached.
- Large files are uploaded in chunks through `writeStream` / `putFile` (Put Block + Put Block List), so they are never loaded fully in memory. Downloads with `readStream` are streamed too.
- Directory listings (also recursive), copy, move, checksum, the `root` and `prefix` options, and read-only disks.
- Custom endpoints, for [Azurite](https://learn.microsoft.com/azure/storage/common/storage-use-azurite), sovereign clouds or custom domains.

## Installation

```bash
composer require maize-tech/laravel-azure-blob-storage
```

The service provider is registered automatically.

## Configuration

Add a disk to `config/filesystems.php`:

```php
'disks' => [

    'azure' => [
        'driver' => 'azure-blob',
        'account' => env('AZURE_STORAGE_ACCOUNT'),
        'container' => env('AZURE_STORAGE_CONTAINER'),

        // 1) Shared Key (storage account access key)
        'key' => env('AZURE_STORAGE_KEY'),

        // 2) ...or a SAS token
        // 'sas_token' => env('AZURE_STORAGE_SAS_TOKEN'),

        // 3) ...or Microsoft Entra ID (App Registration)
        // 'tenant_id' => env('AZURE_TENANT_ID'),
        // 'client_id' => env('AZURE_CLIENT_ID'),
        // 'client_secret' => env('AZURE_CLIENT_SECRET'),

        // ...or a full connection string (from the Azure portal, "Access keys")
        // 'connection_string' => env('AZURE_STORAGE_CONNECTION_STRING'),

        // Optional
        'url' => env('AZURE_STORAGE_URL'),           // public base URL (e.g. a CDN)
        'endpoint' => env('AZURE_STORAGE_ENDPOINT'), // e.g. Azurite or a custom domain
        'root' => '',
        'throw' => false,
    ],

],
```

The authentication method is picked from the credentials you set. Set `auth` to `shared_key`, `sas` or `entra_id` to choose one explicitly.

### Shared Key

```dotenv
FILESYSTEM_DISK=azure
AZURE_STORAGE_ACCOUNT=mystorageaccount
AZURE_STORAGE_CONTAINER=uploads
AZURE_STORAGE_KEY=base64-account-key==
```

You find the key in the Azure portal under *Storage account → Security + networking → Access keys*.

### Microsoft Entra ID

```dotenv
AZURE_STORAGE_ACCOUNT=mystorageaccount
AZURE_STORAGE_CONTAINER=uploads
AZURE_TENANT_ID=00000000-0000-0000-0000-000000000000
AZURE_CLIENT_ID=00000000-0000-0000-0000-000000000000
AZURE_CLIENT_SECRET=your-client-secret
```

The App Registration needs a data-plane role on the storage account or container, such as **Storage Blob Data Contributor**. A management role like *Contributor* is **not** enough.

Access tokens are cached for 55 minutes (tokens are valid for at least 60 minutes) with the [Saloon cache plugin](https://docs.saloon.dev/installable-plugins/caching-responses), in the default cache store. Use `cache_store` to pick another store. If a token gets revoked, clear it so the next request acquires a new one:

```php
Storage::disk('azure')->getClient()->getConnector()->getCredentials()->tokenProvider->clearToken();
```

For sovereign clouds, set `authority_host` (for example `https://login.microsoftonline.us`) together with the matching `endpoint`.

### SAS token

```dotenv
AZURE_STORAGE_ACCOUNT=mystorageaccount
AZURE_STORAGE_CONTAINER=uploads
AZURE_STORAGE_SAS_TOKEN="sv=2022-11-02&sr=c&sp=racwdl&se=...&sig=..."
```

The token needs the permissions for the operations you use: `r` read, `a`/`c`/`w` write, `d` delete, `l` list. A SAS token cannot sign new URLs, so `temporaryUrl()` is not available with this method.

### All options

| Option | Description | Default |
|---|---|---|
| `account` | Storage account name | from `connection_string` / `endpoint` |
| `container` | Container name (required) | |
| `key` | Account access key (Shared Key) | |
| `sas_token` | SAS token | |
| `tenant_id`, `client_id`, `client_secret` | Microsoft Entra ID App Registration | |
| `connection_string` | Azure Storage connection string | |
| `auth` | Force `shared_key`, `sas` or `entra_id` | auto-detected |
| `endpoint` | Blob service endpoint | `https://{account}.blob.core.windows.net` |
| `authority_host` | Entra ID authority | `https://login.microsoftonline.com` |
| `url` | Base URL for `url()` | the blob endpoint |
| `temporary_url` | Base URL for temporary URLs | the blob endpoint |
| `root` | Path prefix inside the container | `''` |
| `upload_chunk_size` | Block size in bytes for stream uploads | `8388608` (8 MiB) |
| `timeout`, `connect_timeout` | HTTP timeouts in seconds | `60`, `10` |
| `cache_store` | Cache store for tokens and delegation keys | default store |
| `throw`, `read-only`, `prefix` | Standard Laravel disk options (`read-only` and `prefix` need `league/flysystem-read-only` / `league/flysystem-path-prefixing`, as in Laravel) | |

## Usage

Use it like any other Laravel disk:

```php
use Illuminate\Support\Facades\Storage;

$disk = Storage::disk('azure');

$disk->put('invoices/2026/001.pdf', $pdf);
$disk->putFile('avatars', $request->file('avatar'));     // streamed upload
$disk->writeStream('backups/db.sql.gz', fopen($path, 'r'));

$contents = $disk->get('invoices/2026/001.pdf');
$stream = $disk->readStream('backups/db.sql.gz');

$disk->exists('invoices/2026/001.pdf');
$disk->size('invoices/2026/001.pdf');
$disk->lastModified('invoices/2026/001.pdf');
$disk->mimeType('invoices/2026/001.pdf');

$disk->files('invoices');          // ['invoices/readme.txt']
$disk->allFiles('invoices');       // recursive
$disk->directories('invoices');    // ['invoices/2026']

$disk->copy('a.txt', 'b.txt');
$disk->move('b.txt', 'archive/b.txt');
$disk->delete('archive/b.txt');
$disk->deleteDirectory('invoices/2025');
```

### Blob properties and metadata

```php
$disk->put('report.pdf', $pdf, [
    'mimetype' => 'application/pdf',          // detected automatically when omitted
    'cache_control' => 'public, max-age=3600',
    'content_disposition' => 'inline',
    'metadata' => ['customer' => '42'],       // stored as x-ms-meta-* headers
]);
```

### URLs

```php
// Public URL (the container must allow anonymous read access, or use a CDN)
$disk->url('images/logo.png');

// Signed, time-limited download URL (SAS)
$disk->temporaryUrl('invoices/2026/001.pdf', now()->addMinutes(15), [
    'ResponseContentDisposition' => 'attachment; filename="invoice.pdf"',
    'ResponseContentType' => 'application/pdf',
]);

// Signed upload URL: the client sends a PUT with the returned headers
['url' => $url, 'headers' => $headers] = $disk->temporaryUploadUrl('uploads/video.mp4', now()->addMinutes(30));
```

With Entra ID credentials, temporary URLs are user delegation SAS and are valid for at most 7 days.

### Visibility

Azure Blob Storage has no per-blob ACLs. Public access is set on the container. `setVisibility()` and `getVisibility()` throw an exception, and the `visibility` option of `put()` is ignored.

### Low level client

```php
$client = Storage::disk('azure')->getClient(); // Maize\BlobStorage\Services\BlobStorageClient

$properties = $client->getBlobProperties('invoices/2026/001.pdf'); // etag, md5, metadata, ...
```

## Testing

```bash
composer test
```

The integration tests run against [Azurite](https://github.com/Azure/Azurite) and are skipped when it is not running:

```bash
npx --package=azurite azurite-blob --inMemoryPersistence --blobHost 127.0.0.1 --blobPort 10000
composer test
```

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Credits

- [Enrico De Lazzari](https://github.com/enricodelazzari)
- [All Contributors](../../contributors)

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
