<?php

namespace EnricoDeLazzari\BlobStorage\Credentials;

use Psr\Http\Message\RequestInterface;

/**
 * Signs requests with the storage account access key ("Shared Key" authorization).
 *
 * @see https://learn.microsoft.com/rest/api/storageservices/authorize-with-shared-key
 */
final readonly class SharedKeyCredentials implements Credentials
{
    public function __construct(
        public string $accountName,
        #[\SensitiveParameter]
        public string $accountKey,
    ) {}

    public function authorize(RequestInterface $request): RequestInterface
    {
        $contentLength = $request->getHeaderLine('Content-Length');

        if ($contentLength === '' && ($size = $request->getBody()->getSize()) !== null && $size > 0) {
            $contentLength = (string) $size;
            $request = $request->withHeader('Content-Length', $contentLength);
        }

        $stringToSign = implode("\n", [
            strtoupper($request->getMethod()),
            $request->getHeaderLine('Content-Encoding'),
            $request->getHeaderLine('Content-Language'),
            $contentLength === '0' ? '' : $contentLength,
            $request->getHeaderLine('Content-MD5'),
            $request->getHeaderLine('Content-Type'),
            '', // Date: we always send x-ms-date instead.
            $request->getHeaderLine('If-Modified-Since'),
            $request->getHeaderLine('If-Match'),
            $request->getHeaderLine('If-None-Match'),
            $request->getHeaderLine('If-Unmodified-Since'),
            $request->getHeaderLine('Range'),
        ])."\n".$this->canonicalizedHeaders($request).$this->canonicalizedResource($request);

        return $request->withHeader(
            'Authorization',
            "SharedKey {$this->accountName}:".$this->sign($stringToSign),
        );
    }

    /**
     * Compute the base64 HMAC-SHA256 signature of the given string with the account key.
     */
    public function sign(string $stringToSign): string
    {
        return base64_encode(hash_hmac('sha256', $stringToSign, base64_decode($this->accountKey, true) ?: '', true));
    }

    private function canonicalizedHeaders(RequestInterface $request): string
    {
        $headers = [];

        foreach ($request->getHeaders() as $name => $values) {
            $name = strtolower(trim((string) $name));

            if (! str_starts_with($name, 'x-ms-')) {
                continue;
            }

            $headers[$name] = preg_replace('/\s+/', ' ', trim(implode(',', $values)));
        }

        ksort($headers, SORT_STRING);

        $canonicalized = '';

        foreach ($headers as $name => $value) {
            $canonicalized .= "{$name}:{$value}\n";
        }

        return $canonicalized;
    }

    private function canonicalizedResource(RequestInterface $request): string
    {
        $path = $request->getUri()->getPath();
        $resource = '/'.$this->accountName.($path === '' ? '/' : $path);

        $parameters = [];

        foreach (QueryString::parse($request->getUri()->getQuery()) as [$name, $value]) {
            $parameters[strtolower($name)][] = $value;
        }

        ksort($parameters, SORT_STRING);

        foreach ($parameters as $name => $values) {
            sort($values, SORT_STRING);
            $resource .= "\n{$name}:".implode(',', $values);
        }

        return $resource;
    }
}
