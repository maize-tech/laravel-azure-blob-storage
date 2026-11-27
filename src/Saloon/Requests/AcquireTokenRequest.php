<?php

namespace EnricoDeLazzari\BlobStorage\Saloon\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasFormBody;

class AcquireTokenRequest extends Request implements HasBody
{
    use HasFormBody;

    protected Method $method = Method::POST;

    public ?int $tries = 3;

    public ?int $retryInterval = 1000;

    public ?bool $useExponentialBackoff = true;

    public function __construct(
        protected readonly string $clientId,
        #[\SensitiveParameter]
        protected readonly string $clientSecret,
        protected readonly string $scope = 'https://storage.azure.com/.default',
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
