<?php

use EnricoDeLazzari\BlobStorage\Credentials\SharedKeyCredentials;
use EnricoDeLazzari\BlobStorage\Tests\TestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\Request;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
 * End-to-end tests against the Azurite emulator. Start it with:
 *   npx azurite-blob --inMemoryPersistence --blobHost 127.0.0.1 --blobPort 10000
 */

beforeEach(function () {
    if (azuriteEndpoint() === null) {
        $this->markTestSkipped('Azurite is not running.');
    }

    $this->container = 'test-'.Str::lower(Str::random(12));

    // Create the container with a raw, Shared Key signed request.
    $credentials = new SharedKeyCredentials(TestCase::AZURITE_ACCOUNT, TestCase::AZURITE_KEY);
    $request = $credentials->authorize(new Request('PUT', azuriteEndpoint()."/{$this->container}?restype=container", [
        'x-ms-date' => gmdate('D, d M Y H:i:s').' GMT',
        'x-ms-version' => '2024-11-04',
    ]));

    expect((new Client)->send($request)->getStatusCode())->toBe(201);

    config()->set('filesystems.disks.azurite', [
        'driver' => 'azure-blob',
        'endpoint' => azuriteEndpoint(),
        'key' => TestCase::AZURITE_KEY,
        'container' => $this->container,
        'upload_chunk_size' => 1024,
        'throw' => true,
    ]);
})->group('integration');

function azurite(): Filesystem
{
    return Storage::disk('azurite');
}

it('writes, reads and deletes blobs', function () {
    $disk = azurite();

    $disk->put('docs/hello world.txt', 'Hello Azure!');

    expect($disk->exists('docs/hello world.txt'))->toBeTrue()
        ->and($disk->get('docs/hello world.txt'))->toBe('Hello Azure!')
        ->and($disk->size('docs/hello world.txt'))->toBe(12)
        ->and($disk->mimeType('docs/hello world.txt'))->toBe('text/plain')
        ->and($disk->lastModified('docs/hello world.txt'))->toBeGreaterThan(time() - 300)
        ->and($disk->checksum('docs/hello world.txt'))->toBe(md5('Hello Azure!'));

    $disk->delete('docs/hello world.txt');

    expect($disk->exists('docs/hello world.txt'))->toBeFalse();
})->group('integration');

it('uploads streams in blocks', function () {
    $contents = random_bytes(5000);
    $stream = fopen('php://temp', 'w+');
    fwrite($stream, $contents);
    rewind($stream);

    azurite()->writeStream('big/file.bin', $stream, ['mimetype' => 'application/x-test', 'cache_control' => 'max-age=60']);

    $read = azurite()->readStream('big/file.bin');

    expect(stream_get_contents($read))->toBe($contents)
        ->and(azurite()->mimeType('big/file.bin'))->toBe('application/x-test')
        ->and(azurite()->checksum('big/file.bin'))->toBe(md5($contents));
})->group('integration');

it('lists, copies, moves and deletes directories', function () {
    $disk = azurite();

    $disk->put('a/one.txt', '1');
    $disk->put('a/b/two.txt', '2');
    $disk->put('root.txt', 'r');

    expect($disk->files('a'))->toBe(['a/one.txt'])
        ->and($disk->allFiles('a'))->toEqualCanonicalizing(['a/one.txt', 'a/b/two.txt'])
        ->and($disk->directories())->toBe(['a'])
        ->and($disk->allDirectories())->toBe(['a', 'a/b'])
        ->and($disk->allDirectories('a'))->toBe(['a/b'])
        ->and($disk->directoryExists('a/b'))->toBeTrue()
        ->and($disk->directoryExists('missing'))->toBeFalse();

    $disk->copy('root.txt', 'copy.txt');
    $disk->move('a/one.txt', 'moved/one.txt');

    expect($disk->get('copy.txt'))->toBe('r')
        ->and($disk->exists('a/one.txt'))->toBeFalse()
        ->and($disk->get('moved/one.txt'))->toBe('1');

    $disk->deleteDirectory('a');

    expect($disk->allFiles())->toEqualCanonicalizing(['root.txt', 'copy.txt', 'moved/one.txt']);
})->group('integration');

it('serves temporary urls and accepts temporary uploads', function () {
    $disk = azurite();
    $http = new Client(['http_errors' => false]);

    $disk->put('private/report.txt', 'secret');

    $url = $disk->temporaryUrl('private/report.txt', now()->addMinutes(5), [
        'ResponseContentDisposition' => 'attachment; filename="report.txt"',
    ]);
    $response = $http->get($url);

    expect($response->getStatusCode())->toBe(200)
        ->and((string) $response->getBody())->toBe('secret')
        ->and($response->getHeaderLine('Content-Disposition'))->toBe('attachment; filename="report.txt"');

    // A tampered signature must be rejected.
    expect($http->get(str_replace('sp=r', 'sp=rw', $url))->getStatusCode())->toBe(403);

    $upload = $disk->temporaryUploadUrl('incoming/upload.txt', now()->addMinutes(5));
    $response = $http->put($upload['url'], ['headers' => $upload['headers'], 'body' => 'uploaded']);

    expect($response->getStatusCode())->toBe(201)
        ->and($disk->get('incoming/upload.txt'))->toBe('uploaded');
})->group('integration');

it('works with a SAS token', function () {
    azurite()->put('shared.txt', 'via sas');

    $start = now()->subMinutes(5)->utc()->format('Y-m-d\TH:i:s\Z');
    $expiry = now()->addHour()->utc()->format('Y-m-d\TH:i:s\Z');

    // Container-level service SAS with read, write, delete and list permissions.
    $stringToSign = implode("\n", [
        'rwdl', $start, $expiry, '/blob/'.TestCase::AZURITE_ACCOUNT."/{$this->container}",
        '', '', '', '2022-11-02', 'c', '', '', '', '', '', '', '',
    ]);
    $signature = (new SharedKeyCredentials(TestCase::AZURITE_ACCOUNT, TestCase::AZURITE_KEY))->sign($stringToSign);

    config()->set('filesystems.disks.azurite-sas', [
        'driver' => 'azure-blob',
        'endpoint' => azuriteEndpoint(),
        'container' => $this->container,
        'sas_token' => http_build_query([
            'sv' => '2022-11-02', 'sr' => 'c', 'sp' => 'rwdl', 'st' => $start, 'se' => $expiry, 'sig' => $signature,
        ], encoding_type: PHP_QUERY_RFC3986),
        'throw' => true,
    ]);

    $disk = Storage::disk('azurite-sas');

    $disk->put('from-sas.txt', 'written with sas');

    expect($disk->get('shared.txt'))->toBe('via sas')
        ->and($disk->files())->toEqualCanonicalizing(['shared.txt', 'from-sas.txt']);

    $disk->delete('from-sas.txt');

    expect($disk->exists('from-sas.txt'))->toBeFalse();
})->group('integration');

it('respects the root option', function () {
    config()->set('filesystems.disks.azurite.root', 'tenant-1');

    Storage::disk('azurite')->put('file.txt', 'scoped');

    config()->set('filesystems.disks.azurite.root', null);
    Storage::forgetDisk('azurite');

    expect(Storage::disk('azurite')->get('tenant-1/file.txt'))->toBe('scoped');
})->group('integration');
