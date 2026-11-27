<?php

namespace EnricoDeLazzari\BlobStorage\Saloon\Requests;

use Saloon\Enums\Method;

/**
 * @see https://learn.microsoft.com/rest/api/storageservices/delete-blob
 */
class DeleteBlob extends BlobRequest
{
    protected Method $method = Method::DELETE;

    protected function defaultHeaders(): array
    {
        return ['x-ms-delete-snapshots' => 'include'];
    }
}
