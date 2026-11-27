<?php

namespace EnricoDeLazzari\BlobStorage\Exceptions;

use InvalidArgumentException;

class InvalidConfiguration extends InvalidArgumentException
{
    public static function missing(string $key): self
    {
        return new self("The Azure Blob Storage disk configuration is missing the [{$key}] option.");
    }

    public static function missingCredentials(): self
    {
        return new self(
            'No credentials configured for the Azure Blob Storage disk. '
            .'Set either [key] (Shared Key), [sas_token] (SAS) or [tenant_id], [client_id] and [client_secret] (Microsoft Entra ID).'
        );
    }

    public static function invalidConnectionString(string $reason): self
    {
        return new self("Invalid Azure Storage connection string: {$reason}");
    }
}
