<?php

namespace EnricoDeLazzari\BlobStorage\Saloon\Requests;

use Saloon\Enums\Method;

/**
 * @see https://learn.microsoft.com/rest/api/storageservices/get-blob-properties
 */
class GetBlobProperties extends BlobRequest
{
    protected Method $method = Method::HEAD;
}
