<?php

use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToWriteFile;
use Maize\BlobStorage\AzureBlobStorageFilesystemAdapter;
use Maize\BlobStorage\Saloon\Requests\DeleteBlob;
use Maize\BlobStorage\Saloon\Requests\GetBlob;
use Maize\BlobStorage\Saloon\Requests\GetBlobProperties;
use Maize\BlobStorage\Saloon\Requests\ListBlobs;
use Maize\BlobStorage\Saloon\Requests\PutBlob;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Request;
use Saloon\Http\Response;

it('registers the azure-blob driver', function () {
    expect(Storage::disk('azure'))->toBeInstanceOf(AzureBlobStorageFilesystemAdapter::class);
});

it('uploads a blob signed with the shared key', function () {
    $mock = MockClient::global([PutBlob::class => MockResponse::make('', 201)]);

    expect(Storage::disk('azure')->put('docs/hello world.txt', 'Hello!', ['metadata' => ['owner' => 'me']]))->toBeTrue();

    $mock->assertSent(function (Request $request, Response $response) {
        $psr = $response->getPsrRequest();

        return $request instanceof PutBlob
            && (string) $psr->getUri() === 'https://myaccount.blob.core.windows.net/files/docs/hello%20world.txt'
            && $psr->getMethod() === 'PUT'
            && $psr->getHeaderLine('x-ms-blob-type') === 'BlockBlob'
            && $psr->getHeaderLine('x-ms-blob-content-type') === 'text/plain'
            && $psr->getHeaderLine('x-ms-meta-owner') === 'me'
            && $psr->getHeaderLine('x-ms-version') !== ''
            && $psr->getHeaderLine('x-ms-date') !== ''
            && str_starts_with($psr->getHeaderLine('Authorization'), 'SharedKey myaccount:')
            && (string) $psr->getBody() === 'Hello!';
    });
});

it('reads a blob', function () {
    MockClient::global([GetBlob::class => MockResponse::make('content', 200)]);

    expect(Storage::disk('azure')->get('file.txt'))->toBe('content');
});

it('checks whether a blob exists', function () {
    MockClient::global([
        GetBlobProperties::class => MockResponse::make('', 404, ['x-ms-error-code' => 'BlobNotFound']),
        ListBlobs::class => MockResponse::make('<?xml version="1.0"?><EnumerationResults><Blobs /><NextMarker /></EnumerationResults>'),
    ]);

    expect(Storage::disk('azure')->fileExists('missing.txt'))->toBeFalse()
        ->and(Storage::disk('azure')->exists('missing.txt'))->toBeFalse();
});

it('reads the blob metadata', function () {
    MockClient::global([
        GetBlobProperties::class => MockResponse::make('', 200, [
            'Content-Length' => '42',
            'Content-Type' => 'application/pdf',
            'Last-Modified' => 'Fri, 27 Nov 2026 10:00:00 GMT',
        ]),
    ]);

    $disk = Storage::disk('azure');

    expect($disk->size('file.pdf'))->toBe(42)
        ->and($disk->mimeType('file.pdf'))->toBe('application/pdf')
        ->and($disk->lastModified('file.pdf'))->toBe(strtotime('2026-11-27 10:00:00 UTC'));
});

it('lists files and directories', function () {
    $mock = MockClient::global([
        ListBlobs::class => MockResponse::make(<<<'XML'
            <?xml version="1.0" encoding="utf-8"?>
            <EnumerationResults ServiceEndpoint="https://myaccount.blob.core.windows.net/" ContainerName="files">
              <Prefix>docs/</Prefix>
              <Delimiter>/</Delimiter>
              <Blobs>
                <Blob>
                  <Name>docs/a.txt</Name>
                  <Properties>
                    <Last-Modified>Fri, 27 Nov 2026 10:00:00 GMT</Last-Modified>
                    <Content-Length>3</Content-Length>
                    <Content-Type>text/plain</Content-Type>
                  </Properties>
                </Blob>
                <BlobPrefix><Name>docs/sub/</Name></BlobPrefix>
              </Blobs>
              <NextMarker />
            </EnumerationResults>
            XML, 200, ['Content-Type' => 'application/xml']),
    ]);

    $disk = Storage::disk('azure');

    expect($disk->files('docs'))->toBe(['docs/a.txt'])
        ->and($disk->directories('docs'))->toBe(['docs/sub']);

    $mock->assertSent(function (Request $request, Response $response) {
        parse_str($response->getPsrRequest()->getUri()->getQuery(), $query);

        return $request instanceof ListBlobs
            && $query === ['restype' => 'container', 'comp' => 'list', 'prefix' => 'docs/', 'delimiter' => '/'];
    });
});

it('follows the list pagination', function () {
    $page = fn (string $name, string $next) => MockResponse::make(
        "<?xml version=\"1.0\"?><EnumerationResults><Blobs><Blob><Name>{$name}</Name><Properties><Content-Length>1</Content-Length></Properties></Blob></Blobs><NextMarker>{$next}</NextMarker></EnumerationResults>",
        200,
        ['Content-Type' => 'application/xml'],
    );

    MockClient::global([$page('a.txt', 'marker-1'), $page('b.txt', '')]);

    expect(Storage::disk('azure')->allFiles())->toBe(['a.txt', 'b.txt']);
});

it('deletes blobs', function () {
    $mock = MockClient::global([DeleteBlob::class => MockResponse::make('', 202)]);

    expect(Storage::disk('azure')->delete('file.txt'))->toBeTrue();

    $mock->assertSent(DeleteBlob::class);
});

it('wraps Azure errors in Flysystem exceptions', function () {
    MockClient::global([
        PutBlob::class => MockResponse::make(
            '<?xml version="1.0" encoding="utf-8"?><Error><Code>AuthorizationFailure</Code><Message>This request is not authorized.</Message></Error>',
            403,
        ),
    ]);

    config()->set('filesystems.disks.azure.throw', true);

    Storage::disk('azure')->put('file.txt', 'x');
})->throws(UnableToWriteFile::class, 'AuthorizationFailure');

it('builds public urls', function () {
    expect(Storage::disk('azure')->url('docs/a b.txt'))
        ->toBe('https://myaccount.blob.core.windows.net/files/docs/a%20b.txt');

    config()->set('filesystems.disks.azure.url', 'https://cdn.example.com');
    Storage::forgetDisk('azure');

    expect(Storage::disk('azure')->url('docs/a.txt'))->toBe('https://cdn.example.com/docs/a.txt');
});

it('applies the root to paths and urls', function () {
    config()->set('filesystems.disks.azure.root', 'tenant-1');

    $mock = MockClient::global([PutBlob::class => MockResponse::make('', 201)]);

    Storage::disk('azure')->put('a.txt', 'x');

    $mock->assertSent(fn (Request $request, Response $response) => $response->getPsrRequest()->getUri()->getPath() === '/files/tenant-1/a.txt');

    expect(Storage::disk('azure')->url('a.txt'))->toBe('https://myaccount.blob.core.windows.net/files/tenant-1/a.txt');
});

it('applies the prefix option to paths and urls', function () {
    config()->set('filesystems.disks.azure.prefix', 'tenant-2');

    $mock = MockClient::global([PutBlob::class => MockResponse::make('', 201)]);

    Storage::disk('azure')->put('a.txt', 'x');

    $mock->assertSent(fn (Request $request, Response $response) => $response->getPsrRequest()->getUri()->getPath() === '/files/tenant-2/a.txt');

    expect(Storage::disk('azure')->url('a.txt'))->toBe('https://myaccount.blob.core.windows.net/files/tenant-2/a.txt');
});

it('rejects writes on read-only disks', function () {
    config()->set('filesystems.disks.azure.read-only', true);
    config()->set('filesystems.disks.azure.throw', true);

    $mock = MockClient::global([PutBlob::class => MockResponse::make('', 201)]);

    try {
        Storage::disk('azure')->put('a.txt', 'x');
    } finally {
        $mock->assertNothingSent();
    }
})->throws(UnableToWriteFile::class);
