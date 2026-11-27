<?php

namespace EnricoDeLazzari\BlobStorage\Exceptions;

use RuntimeException;
use Saloon\Http\Response;
use Throwable;

class BlobStorageException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?string $errorCode = null,
        public readonly ?int $status = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $status ?? 0, $previous);
    }

    public static function fromResponse(Response $response, ?Throwable $previous = null): self
    {
        $errorCode = $response->header('x-ms-error-code');
        $errorCode = is_array($errorCode) ? ($errorCode[0] ?? null) : $errorCode;
        $message = null;

        $body = $response->body();

        if ($body !== '' && str_contains($body, '<Error>')) {
            $previousUseErrors = libxml_use_internal_errors(true);
            $xml = simplexml_load_string($body);
            libxml_use_internal_errors($previousUseErrors);

            if ($xml !== false) {
                $errorCode ??= isset($xml->Code) ? (string) $xml->Code : null;
                $message = isset($xml->Message) ? trim((string) $xml->Message) : null;
            }
        }

        return new self(
            message: sprintf(
                'Azure Blob Storage request failed with status %d%s%s',
                $response->status(),
                $errorCode ? " ({$errorCode})" : '',
                $message ? ": {$message}" : '',
            ),
            errorCode: $errorCode,
            status: $response->status(),
            previous: $previous,
        );
    }
}
