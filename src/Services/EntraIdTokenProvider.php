<?php

namespace EnricoDeLazzari\BlobStorage\Services;

use EnricoDeLazzari\BlobStorage\Exceptions\EntraIdAuthenticationException;
use EnricoDeLazzari\BlobStorage\Saloon\Connectors\EntraIdConnector;
use EnricoDeLazzari\BlobStorage\Saloon\Requests\AcquireTokenRequest;
use Illuminate\Contracts\Cache\Repository;
use Throwable;

/**
 * Acquires (and caches) OAuth 2.0 access tokens for Azure Storage through the
 * Microsoft Entra ID client credentials flow.
 */
class EntraIdTokenProvider
{
    public const string SCOPE = 'https://storage.azure.com/.default';

    public function __construct(
        protected readonly EntraIdConnector $connector,
        protected readonly Repository $cache,
        protected readonly string $tenantId,
        protected readonly string $clientId,
        #[\SensitiveParameter]
        protected readonly string $clientSecret,
        protected readonly int $expiryMargin = 300,
    ) {}

    public function getAccessToken(): string
    {
        $cached = $this->cache->get($this->cacheKey());

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        [$token, $expiresIn] = $this->requestToken();

        $ttl = $expiresIn - $this->expiryMargin;

        if ($ttl > 0) {
            $this->cache->put($this->cacheKey(), $token, $ttl);
        }

        return $token;
    }

    public function clearToken(): void
    {
        $this->cache->forget($this->cacheKey());
    }

    public function cacheKey(): string
    {
        return 'blob-storage:entra-id-token:'.hash('sha256', implode('|', [$this->tenantId, $this->clientId, self::SCOPE]));
    }

    /**
     * @return array{0: string, 1: int}
     */
    protected function requestToken(): array
    {
        try {
            $response = $this->connector->send(new AcquireTokenRequest(
                clientId: $this->clientId,
                clientSecret: $this->clientSecret,
                scope: self::SCOPE,
            ));

            $token = $response->json('access_token');

            if (! is_string($token) || $token === '') {
                throw new EntraIdAuthenticationException('No access token in the Microsoft Entra ID response.');
            }

            return [$token, (int) ($response->json('expires_in') ?? 3600)];
        } catch (EntraIdAuthenticationException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new EntraIdAuthenticationException(
                "Failed to acquire an Azure Storage access token from Microsoft Entra ID: {$e->getMessage()}",
                previous: $e,
            );
        }
    }
}
