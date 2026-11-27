<?php

namespace EnricoDeLazzari\BlobStorage\Saloon\Requests;

use Saloon\Http\Request;

abstract class BlobRequest extends Request
{
    public function __construct(
        protected readonly string $container,
        protected readonly string $blob,
    ) {}

    public function resolveEndpoint(): string
    {
        return BlobPath::encode($this->container, $this->blob);
    }
}
