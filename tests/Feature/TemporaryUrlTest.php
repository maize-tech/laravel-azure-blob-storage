<?php

use EnricoDeLazzari\BlobStorage\Saloon\Requests\AcquireTokenRequest;
use EnricoDeLazzari\BlobStorage\Saloon\Requests\GetUserDelegationKey;
use Illuminate\Support\Facades\Storage;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

it('creates a service SAS temporary url with the account key', function () {
    $expiry = new DateTimeImmutable('2026-11-27 12:00:00', new DateTimeZone('Europe/Rome'));

    $url = Storage::disk('azure')->temporaryUrl('docs/report.pdf', $expiry, [
        'ResponseContentDisposition' => 'attachment; filename="report.pdf"',
    ]);

    $parts = parse_url($url);
    parse_str($parts['query'], $query);

    $stringToSign = implode("\n", [
        'r', '', '2026-11-27T11:00:00Z', '/blob/myaccount/files/docs/report.pdf',
        '', '', '', '2022-11-02', 'b', '', '', '',
        'attachment; filename="report.pdf"', '', '', '',
    ]);

    expect($parts['scheme'].'://'.$parts['host'].$parts['path'])->toBe('https://myaccount.blob.core.windows.net/files/docs/report.pdf')
        ->and($query)->toMatchArray([
            'sp' => 'r',
            'se' => '2026-11-27T11:00:00Z',
            'sv' => '2022-11-02',
            'sr' => 'b',
            'rscd' => 'attachment; filename="report.pdf"',
            'sig' => base64_encode(hash_hmac('sha256', $stringToSign, 'secret-key', true)),
        ]);
});

it('creates temporary upload urls', function () {
    $upload = Storage::disk('azure')->temporaryUploadUrl('incoming/file.bin', now()->addMinutes(10));

    parse_str(parse_url($upload['url'], PHP_URL_QUERY), $query);

    expect($query['sp'])->toBe('cw')
        ->and($upload['headers'])->toBe(['x-ms-blob-type' => 'BlockBlob']);
});

it('replaces the temporary url host when configured', function () {
    config()->set('filesystems.disks.azure.temporary_url', 'https://files.example.com');

    expect(Storage::disk('azure')->temporaryUrl('a.txt', now()->addHour()))
        ->toStartWith('https://files.example.com/files/a.txt?');
});

it('creates a user delegation SAS with Entra ID credentials and caches the key', function () {
    $mock = MockClient::global([
        AcquireTokenRequest::class => MockResponse::make(['access_token' => 'token-123', 'expires_in' => 3599]),
        GetUserDelegationKey::class => MockResponse::make(<<<'XML'
            <?xml version="1.0" encoding="utf-8"?>
            <UserDelegationKey>
              <SignedOid>oid</SignedOid>
              <SignedTid>tid</SignedTid>
              <SignedStart>2026-11-27T09:55:00Z</SignedStart>
              <SignedExpiry>2026-12-04T09:55:00Z</SignedExpiry>
              <SignedService>b</SignedService>
              <SignedVersion>2024-11-04</SignedVersion>
              <Value>ZGVsZWdhdGlvbi1rZXk=</Value>
            </UserDelegationKey>
            XML, 200, ['Content-Type' => 'application/xml']),
    ]);

    $this->travelTo(new DateTimeImmutable('2026-11-27T10:00:00Z'));

    $disk = Storage::disk('azure-entra');
    $expiry = new DateTimeImmutable('2026-11-27T11:00:00Z');

    $url = $disk->temporaryUrl('a.txt', $expiry);
    $disk->temporaryUrl('b.txt', $expiry);

    parse_str(parse_url($url, PHP_URL_QUERY), $query);

    $stringToSign = implode("\n", [
        'r', '', '2026-11-27T11:00:00Z', '/blob/myaccount/files/a.txt',
        'oid', 'tid', '2026-11-27T09:55:00Z', '2026-12-04T09:55:00Z', 'b', '2024-11-04',
        '', '', '', '', '', '2022-11-02', 'b', '', '', '', '', '', '', '',
    ]);

    expect($query)->toMatchArray([
        'skoid' => 'oid',
        'sktid' => 'tid',
        'sks' => 'b',
        'sig' => base64_encode(hash_hmac('sha256', $stringToSign, 'delegation-key', true)),
    ]);

    $mock->assertSentCount(1, GetUserDelegationKey::class);
    $mock->assertSent(fn ($request, $response) => $request instanceof GetUserDelegationKey
        && $response->getPsrRequest()->getHeaderLine('Authorization') === 'Bearer token-123');
});

it('cannot create temporary urls with a SAS token', function () {
    $disk = Storage::disk('azure-sas');

    expect($disk->providesTemporaryUrls())->toBeFalse();

    $disk->temporaryUrl('a.txt', now()->addHour());
})->throws(RuntimeException::class, 'cannot create temporary URLs');
