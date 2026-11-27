<?php

use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToReadFile;
use Maize\BlobStorage\Credentials\EntraIdCredentials;
use Maize\BlobStorage\Exceptions\EntraIdAuthenticationException;
use Maize\BlobStorage\Saloon\Connectors\EntraIdConnector;
use Maize\BlobStorage\Saloon\Requests\AcquireTokenRequest;
use Maize\BlobStorage\Saloon\Requests\GetBlob;
use Maize\BlobStorage\Services\EntraIdTokenProvider;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\Request;
use Saloon\Http\Response;

it('acquires an Entra ID token once and reuses it from the cache', function () {
    $mock = MockClient::global([
        AcquireTokenRequest::class => MockResponse::make(['access_token' => 'token-123', 'expires_in' => 3599]),
        GetBlob::class => MockResponse::make('content'),
    ]);

    $disk = Storage::disk('azure-entra');

    expect($disk->get('a.txt'))->toBe('content')
        ->and($disk->get('b.txt'))->toBe('content');

    $mock->assertSentCount(1, AcquireTokenRequest::class);

    $mock->assertSent(function (Request $request, Response $response) {
        if (! $request instanceof AcquireTokenRequest) {
            return false;
        }

        $psr = $response->getPsrRequest();
        parse_str((string) $psr->getBody(), $body);

        return (string) $psr->getUri() === 'https://login.microsoftonline.com/tenant-id/oauth2/v2.0/token'
            && $body === [
                'client_id' => 'client-id',
                'client_secret' => 'client-secret',
                'scope' => 'https://storage.azure.com/.default',
                'grant_type' => 'client_credentials',
            ];
    });

    $mock->assertSent(fn (Request $request, Response $response) => $request instanceof GetBlob
        && $response->getPsrRequest()->getHeaderLine('Authorization') === 'Bearer token-123');
});

it('reports Entra ID authentication failures', function () {
    MockClient::global([
        AcquireTokenRequest::class => MockResponse::make(['error' => 'invalid_client'], 401),
        GetBlob::class => MockResponse::make('content'),
    ]);

    config()->set('filesystems.disks.azure-entra.throw', true);

    try {
        Storage::disk('azure-entra')->get('a.txt');
    } catch (UnableToReadFile $e) {
        expect($e->getPrevious())->toBeInstanceOf(EntraIdAuthenticationException::class);

        throw $e;
    }
})->throws(UnableToReadFile::class, 'Microsoft Entra ID');

it('appends the SAS token to every request', function () {
    $mock = MockClient::global([GetBlob::class => MockResponse::make('content')]);

    Storage::disk('azure-sas')->get('a b.txt');

    $mock->assertSent(function (Request $request, Response $response) {
        $uri = $response->getPsrRequest()->getUri();

        return $uri->getPath() === '/files/a%20b.txt'
            && $uri->getQuery() === 'sv=2022-11-02&ss=b&sig=abc%2B123'
            && ! $response->getPsrRequest()->hasHeader('Authorization');
    });
});

it('acquires a new token after clearing the cached one', function () {
    $mock = MockClient::global([
        AcquireTokenRequest::class => MockResponse::make(['access_token' => 'token-123', 'expires_in' => 3599]),
        GetBlob::class => MockResponse::make('content'),
    ]);

    $disk = Storage::disk('azure-entra');
    $disk->get('a.txt');

    /** @var EntraIdCredentials $credentials */
    $credentials = $disk->getClient()->getConnector()->getCredentials();
    $credentials->tokenProvider->clearToken();

    $disk->get('b.txt');

    $mock->assertSentCount(2, AcquireTokenRequest::class);
});

it('does not cache failed token responses', function () {
    MockClient::global([
        MockResponse::make(['error' => 'invalid_client'], 401),
        MockResponse::make(['access_token' => 'token-456', 'expires_in' => 3599]),
        MockResponse::make('content'),
    ]);

    $provider = new EntraIdTokenProvider(
        connector: new EntraIdConnector('tenant-id'),
        cache: cache()->store(),
        clientId: 'client-id',
        clientSecret: 'client-secret',
    );

    expect(fn () => $provider->getAccessToken())->toThrow(EntraIdAuthenticationException::class)
        ->and($provider->getAccessToken())->toBe('token-456')
        ->and($provider->getAccessToken())->toBe('token-456');
});
