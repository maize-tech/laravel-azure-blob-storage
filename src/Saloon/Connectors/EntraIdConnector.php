<?php

namespace EnricoDeLazzari\BlobStorage\Saloon\Connectors;

use Saloon\Http\Connector;
use Saloon\Traits\Plugins\AcceptsJson;
use Saloon\Traits\Plugins\AlwaysThrowOnErrors;
use Saloon\Traits\Plugins\HasTimeout;

class EntraIdConnector extends Connector
{
    use AcceptsJson;
    use AlwaysThrowOnErrors;
    use HasTimeout;

    protected int $connectTimeout = 10;

    protected int $requestTimeout = 30;

    public function __construct(
        protected readonly string $tenantId,
        protected readonly string $authorityHost = 'https://login.microsoftonline.com',
    ) {}

    public function resolveBaseUrl(): string
    {
        return rtrim($this->authorityHost, '/').'/'.rawurlencode($this->tenantId);
    }
}
