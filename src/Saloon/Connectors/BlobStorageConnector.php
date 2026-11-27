<?php

namespace EnricoDeLazzari\BlobStorage\Saloon\Connectors;

use EnricoDeLazzari\BlobStorage\Credentials\Credentials;
use EnricoDeLazzari\BlobStorage\Credentials\QueryString;
use Psr\Http\Message\RequestInterface;
use Saloon\Http\Connector;
use Saloon\Http\PendingRequest;
use Saloon\Traits\Plugins\AlwaysThrowOnErrors;
use Saloon\Traits\Plugins\HasTimeout;

class BlobStorageConnector extends Connector
{
    use AlwaysThrowOnErrors;
    use HasTimeout;

    public const string API_VERSION = '2024-11-04';

    public function __construct(
        protected readonly string $endpoint,
        protected readonly Credentials $credentials,
        protected int $connectTimeout = 10,
        protected int $requestTimeout = 60,
    ) {}

    public function resolveBaseUrl(): string
    {
        return rtrim($this->endpoint, '/');
    }

    public function getCredentials(): Credentials
    {
        return $this->credentials;
    }

    protected function defaultHeaders(): array
    {
        return [
            'x-ms-version' => self::API_VERSION,
        ];
    }

    /**
     * Authorization happens on the final PSR-7 request, so that the signature
     * covers exactly the URI, headers and body that will be sent on the wire.
     */
    public function handlePsrRequest(RequestInterface $request, PendingRequest $pendingRequest): RequestInterface
    {
        $uri = $request->getUri();

        // Saloon builds the query with "+" for spaces; Azure expects RFC 3986 encoding.
        $request = $request
            ->withUri($uri->withQuery(QueryString::build(QueryString::parse($uri->getQuery()))))
            ->withHeader('x-ms-date', gmdate('D, d M Y H:i:s').' GMT');

        return $this->credentials->authorize($request);
    }
}
