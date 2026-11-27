<?php

namespace EnricoDeLazzari\BlobStorage\Saloon\Requests;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Traits\Body\HasStringBody;

/**
 * @see https://learn.microsoft.com/rest/api/storageservices/put-block-list
 */
class PutBlockList extends BlobRequest implements HasBody
{
    use HasStringBody;

    protected Method $method = Method::PUT;

    /**
     * @param  list<string>  $blockIds
     * @param  array<string, string>  $blobHeaders
     */
    public function __construct(
        string $container,
        string $blob,
        protected readonly array $blockIds,
        protected readonly array $blobHeaders = [],
    ) {
        parent::__construct($container, $blob);
    }

    protected function defaultQuery(): array
    {
        return ['comp' => 'blocklist'];
    }

    protected function defaultHeaders(): array
    {
        return ['Content-Type' => 'application/xml'] + $this->blobHeaders;
    }

    protected function defaultBody(): string
    {
        $blocks = implode('', array_map(
            fn (string $id) => '<Latest>'.htmlspecialchars($id, ENT_XML1).'</Latest>',
            $this->blockIds,
        ));

        return '<?xml version="1.0" encoding="utf-8"?><BlockList>'.$blocks.'</BlockList>';
    }
}
