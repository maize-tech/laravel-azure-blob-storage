<?php

namespace Maize\BlobStorage\Services;

use Illuminate\Contracts\Cache\Repository;
use Maize\BlobStorage\Exceptions\EntraIdAuthenticationException;
use Maize\BlobStorage\Saloon\Connectors\EntraIdConnector;
use Maize\BlobStorage\Saloon\Requests\AcquireTokenRequest;
use Throwable;

/**
 * Acquires OAuth 2.0 access tokens for Azure Storage through the Microsoft
 * Entra ID client credentials flow. Tokens are cached by the Saloon cache plugin.
 */
class EntraIdTokenProvider
{
    public const string SCOPE = 'https://storage.azure.com/.default';

    public function __construct(
        protected readonly EntraIdConnector $connector,
        protected readonly Repository $cache,
        protected readonly string $clientId,
        #[\SensitiveParameter]
        protected readonly string $clientSecret,
        protected readonly int $cacheTtl = 3300, // 55 minutes (tokens are valid for 60 to 90 minutes)
    ) {}

    public function getAccessToken(): string
    {
        try {
            $token = $this->connector->send($this->request())->json('access_token');
        } catch (Throwable $e) {
            throw new EntraIdAuthenticationException(
                "Failed to acquire an Azure Storage access token from Microsoft Entra ID: {$e->getMessage()}",
                previous: $e,
            );
        }

        if (! is_string($token) || $token === '') {
            throw new EntraIdAuthenticationException('No access token in the Microsoft Entra ID response.');
        }

        return $token;
    }

    /**
     * Forget the cached token, so that the next request acquires a new one.
     */
    public function clearToken(): void
    {
        $this->request()->clearCache($this->connector);
    }

    protected function request(): AcquireTokenRequest
    {
        return new AcquireTokenRequest(
            cache: $this->cache,
            clientId: $this->clientId,
            clientSecret: $this->clientSecret,
            scope: self::SCOPE,
            cacheTtl: $this->cacheTtl,
        );
    }
}
