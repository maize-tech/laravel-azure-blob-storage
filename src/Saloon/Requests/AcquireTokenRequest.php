<?php

namespace Maize\BlobStorage\Saloon\Requests;

use Illuminate\Contracts\Cache\Repository;
use Saloon\CachePlugin\Contracts\Cacheable;
use Saloon\CachePlugin\Contracts\Driver;
use Saloon\CachePlugin\Drivers\LaravelCacheDriver;
use Saloon\CachePlugin\Traits\HasCaching;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Http\PendingRequest;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasFormBody;

/**
 * Microsoft Entra ID client credentials token request. The successful
 * response is cached, so the token is reused until shortly before it expires.
 */
class AcquireTokenRequest extends Request implements Cacheable, HasBody
{
    use HasCaching;
    use HasFormBody;

    protected Method $method = Method::POST;

    public ?int $tries = 3;

    public ?int $retryInterval = 1000;

    public ?bool $useExponentialBackoff = true;

    public function __construct(
        protected readonly Repository $cache,
        protected readonly string $clientId,
        #[\SensitiveParameter]
        protected readonly string $clientSecret,
        protected readonly string $scope = 'https://storage.azure.com/.default',
        protected readonly int $cacheTtl = 3300,
    ) {}

    /**
     * Only retry transient failures: invalid credentials will not fix themselves.
     */
    public function handleRetry(FatalRequestException|RequestException $exception, Request $request): bool
    {
        return $exception instanceof FatalRequestException
            || $exception->getStatus() === 429
            || $exception->getStatus() >= 500;
    }

    public function resolveEndpoint(): string
    {
        return '/oauth2/v2.0/token';
    }

    public function resolveCacheDriver(): Driver
    {
        return new LaravelCacheDriver($this->cache);
    }

    public function cacheExpiryInSeconds(): int
    {
        return $this->cacheTtl;
    }

    /**
     * @return array<Method>
     */
    protected function getCacheableMethods(): array
    {
        return [Method::POST];
    }

    /**
     * The key identifies tenant (in the URL), client and scope, never the secret.
     */
    protected function cacheKey(PendingRequest $pendingRequest): string
    {
        return 'blob-storage:entra-id-token:'.implode('|', [$pendingRequest->getUrl(), $this->clientId, $this->scope]);
    }

    /**
     * @return array<string, string>
     */
    protected function defaultBody(): array
    {
        return [
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'scope' => $this->scope,
            'grant_type' => 'client_credentials',
        ];
    }
}
