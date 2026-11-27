<?php

namespace EnricoDeLazzari\BlobStorage\Saloon\Requests;

use Psr\Http\Message\StreamInterface;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Traits\Body\HasStreamBody;

/**
 * @see https://learn.microsoft.com/rest/api/storageservices/put-block
 */
class PutBlock extends BlobRequest implements HasBody
{
    use HasStreamBody;

    protected Method $method = Method::PUT;

    public function __construct(
        string $container,
        string $blob,
        protected readonly string $blockId,
        protected readonly StreamInterface $contents,
    ) {
        parent::__construct($container, $blob);
    }

    protected function defaultQuery(): array
    {
        return [
            'comp' => 'block',
            'blockid' => $this->blockId,
        ];
    }

    protected function defaultBody(): StreamInterface
    {
        return $this->contents;
    }
}
