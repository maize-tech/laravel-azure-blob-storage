<?php

namespace EnricoDeLazzari\BlobStorage\Credentials;

use Psr\Http\Message\RequestInterface;

interface Credentials
{
    /**
     * Authorize the outgoing PSR-7 request, returning the authorized copy.
     */
    public function authorize(RequestInterface $request): RequestInterface;
}
