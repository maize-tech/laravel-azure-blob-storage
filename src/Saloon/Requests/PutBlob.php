<?php

namespace EnricoDeLazzari\BlobStorage\Saloon\Requests;

use Psr\Http\Message\StreamInterface;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Traits\Body\HasStreamBody;

/**
 * @see https://learn.microsoft.com/rest/api/storageservices/put-blob
 */
class PutBlob extends BlobRequest implements HasBody
{
    use HasStreamBody;

    protected Method $method = Method::PUT;

    /**
     * @param  array<string, string>  $blobHeaders
     */
    public function __construct(
        string $container,
        string $blob,
        protected readonly StreamInterface $contents,
        protected readonly array $blobHeaders = [],
    ) {
        parent::__construct($container, $blob);
    }

    protected function defaultHeaders(): array
    {
        return ['x-ms-blob-type' => 'BlockBlob'] + $this->blobHeaders;
    }

    protected function defaultBody(): StreamInterface
    {
        return $this->contents;
    }
}
