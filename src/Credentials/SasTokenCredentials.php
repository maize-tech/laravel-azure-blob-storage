<?php

namespace EnricoDeLazzari\BlobStorage\Credentials;

use Psr\Http\Message\RequestInterface;

/**
 * Authorizes requests by appending a pre-generated Shared Access Signature (SAS) token.
 *
 * @see https://learn.microsoft.com/rest/api/storageservices/delegate-access-with-shared-access-signature
 */
final readonly class SasTokenCredentials implements Credentials
{
    public string $token;

    public function __construct(
        #[\SensitiveParameter]
        string $token,
    ) {
        $this->token = ltrim(trim($token), '?');
    }

    public function authorize(RequestInterface $request): RequestInterface
    {
        return $request->withUri($request->getUri()->withQuery($this->appendTo($request->getUri()->getQuery())));
    }

    /**
     * Append the SAS token to an existing query string.
     */
    public function appendTo(string $query): string
    {
        return $query === '' ? $this->token : "{$query}&{$this->token}";
    }
}
