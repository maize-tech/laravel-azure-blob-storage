<?php

namespace EnricoDeLazzari\BlobStorage\Saloon\Requests;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * @see https://learn.microsoft.com/rest/api/storageservices/list-blobs
 */
class ListBlobs extends Request
{
    protected Method $method = Method::GET;

    public function __construct(
        protected readonly string $container,
        protected readonly string $prefix = '',
        protected readonly ?string $delimiter = null,
        protected readonly ?string $marker = null,
        protected readonly ?int $maxResults = null,
    ) {}

    public function resolveEndpoint(): string
    {
        return BlobPath::encode($this->container);
    }

    protected function defaultQuery(): array
    {
        return array_filter([
            'restype' => 'container',
            'comp' => 'list',
            'prefix' => $this->prefix,
            'delimiter' => $this->delimiter,
            'marker' => $this->marker,
            'maxresults' => $this->maxResults === null ? null : (string) $this->maxResults,
        ], fn (?string $value) => $value !== null && $value !== '');
    }
}
