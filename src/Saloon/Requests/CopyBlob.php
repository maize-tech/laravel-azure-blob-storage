<?php

namespace EnricoDeLazzari\BlobStorage\Saloon\Requests;

use Saloon\Enums\Method;

/**
 * @see https://learn.microsoft.com/rest/api/storageservices/copy-blob
 */
class CopyBlob extends BlobRequest
{
    protected Method $method = Method::PUT;

    public function __construct(
        string $container,
        string $blob,
        protected readonly string $sourceUrl,
    ) {
        parent::__construct($container, $blob);
    }

    protected function defaultHeaders(): array
    {
        return [
            'x-ms-copy-source' => $this->sourceUrl,
            'Content-Length' => '0',
        ];
    }
}
