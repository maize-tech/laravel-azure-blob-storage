<?php

namespace EnricoDeLazzari\BlobStorage\Credentials;

use EnricoDeLazzari\BlobStorage\Services\EntraIdTokenProvider;
use Psr\Http\Message\RequestInterface;

/**
 * Authorizes requests with an OAuth 2.0 bearer token issued by Microsoft Entra ID
 * through the client credentials flow (App Registration + client secret).
 *
 * @see https://learn.microsoft.com/rest/api/storageservices/authorize-with-azure-active-directory
 */
final readonly class EntraIdCredentials implements Credentials
{
    public function __construct(
        public EntraIdTokenProvider $tokenProvider,
    ) {}

    public function authorize(RequestInterface $request): RequestInterface
    {
        return $request->withHeader('Authorization', 'Bearer '.$this->tokenProvider->getAccessToken());
    }
}
