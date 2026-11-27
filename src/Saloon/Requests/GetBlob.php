<?php

namespace EnricoDeLazzari\BlobStorage\Saloon\Requests;

use Saloon\Enums\Method;

/**
 * @see https://learn.microsoft.com/rest/api/storageservices/get-blob
 */
class GetBlob extends BlobRequest
{
    protected Method $method = Method::GET;

    public function __construct(
        string $container,
        string $blob,
        protected readonly bool $stream = false,
    ) {
        parent::__construct($container, $blob);
    }

    protected function defaultConfig(): array
    {
        return $this->stream ? ['stream' => true] : [];
    }
}
