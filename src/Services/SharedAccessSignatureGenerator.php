<?php

namespace EnricoDeLazzari\BlobStorage\Services;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use EnricoDeLazzari\BlobStorage\Credentials\SharedKeyCredentials;
use EnricoDeLazzari\BlobStorage\Exceptions\BlobStorageException;

/**
 * Generates blob-scoped Shared Access Signatures:
 * - a service SAS, signed with the account key (Shared Key credentials);
 * - a user delegation SAS, signed with a user delegation key (Microsoft Entra ID credentials).
 *
 * @see https://learn.microsoft.com/rest/api/storageservices/create-service-sas
 * @see https://learn.microsoft.com/rest/api/storageservices/create-user-delegation-sas
 */
class SharedAccessSignatureGenerator
{
    public const string SAS_VERSION = '2022-11-02';

    /**
     * Temporary URL options mapped to the SAS response header overrides,
     * accepting both the S3 style keys and the SAS query parameter names.
     */
    protected const array RESPONSE_OVERRIDES = [
        'rscc' => ['ResponseCacheControl', 'rscc'],
        'rscd' => ['ResponseContentDisposition', 'rscd'],
        'rsce' => ['ResponseContentEncoding', 'rsce'],
        'rscl' => ['ResponseContentLanguage', 'rscl'],
        'rsct' => ['ResponseContentType', 'rsct'],
    ];

    public function __construct(
        protected readonly string $accountName,
        protected readonly string $container,
        protected readonly ?SharedKeyCredentials $sharedKey = null,
        protected readonly ?UserDelegationKeyProvider $userDelegationKeys = null,
    ) {}

    public function canSign(): bool
    {
        return $this->sharedKey !== null || $this->userDelegationKeys !== null;
    }

    /**
     * Build the SAS query string for a single blob.
     *
     * @param  string  $permissions  e.g. "r" (read), "cw" (create + write)
     * @param  array<string, mixed>  $options  supports start, ip, protocol and response header overrides
     */
    public function forBlob(string $blob, string $permissions, DateTimeInterface $expiry, array $options = []): string
    {
        $parameters = [
            'sp' => $permissions,
            'st' => isset($options['start']) && $options['start'] instanceof DateTimeInterface ? self::format($options['start']) : '',
            'se' => self::format($expiry),
            'sip' => (string) ($options['ip'] ?? ''),
            'spr' => (string) ($options['protocol'] ?? ''),
            'sv' => self::SAS_VERSION,
            'sr' => 'b',
        ];

        foreach (self::RESPONSE_OVERRIDES as $parameter => $keys) {
            $parameters[$parameter] = '';

            foreach ($keys as $key) {
                if (isset($options[$key])) {
                    $parameters[$parameter] = (string) $options[$key];
                }
            }
        }

        $canonicalizedResource = "/blob/{$this->accountName}/{$this->container}/{$blob}";

        if ($this->sharedKey !== null) {
            $stringToSign = implode("\n", [
                $parameters['sp'],
                $parameters['st'],
                $parameters['se'],
                $canonicalizedResource,
                '', // signedIdentifier
                $parameters['sip'],
                $parameters['spr'],
                $parameters['sv'],
                $parameters['sr'],
                '', // signedSnapshotTime
                '', // signedEncryptionScope
                $parameters['rscc'],
                $parameters['rscd'],
                $parameters['rsce'],
                $parameters['rscl'],
                $parameters['rsct'],
            ]);

            $parameters['sig'] = $this->sharedKey->sign($stringToSign);

            return $this->toQuery($parameters);
        }

        if ($this->userDelegationKeys !== null) {
            $key = $this->userDelegationKeys->getKey($expiry);

            $parameters += [
                'skoid' => $key->signedObjectId,
                'sktid' => $key->signedTenantId,
                'skt' => self::format($key->signedStart),
                'ske' => self::format($key->signedExpiry),
                'sks' => $key->signedService,
                'skv' => $key->signedVersion,
            ];

            $stringToSign = implode("\n", [
                $parameters['sp'],
                $parameters['st'],
                $parameters['se'],
                $canonicalizedResource,
                $parameters['skoid'],
                $parameters['sktid'],
                $parameters['skt'],
                $parameters['ske'],
                $parameters['sks'],
                $parameters['skv'],
                '', // signedAuthorizedUserObjectId
                '', // signedUnauthorizedUserObjectId
                '', // signedCorrelationId
                $parameters['sip'],
                $parameters['spr'],
                $parameters['sv'],
                $parameters['sr'],
                '', // signedSnapshotTime
                '', // signedEncryptionScope
                $parameters['rscc'],
                $parameters['rscd'],
                $parameters['rsce'],
                $parameters['rscl'],
                $parameters['rsct'],
            ]);

            $parameters['sig'] = base64_encode(hash_hmac('sha256', $stringToSign, base64_decode($key->value, true) ?: '', true));

            return $this->toQuery($parameters);
        }

        throw new BlobStorageException(
            'Temporary URLs require Shared Key (account key) or Microsoft Entra ID credentials: a SAS token cannot sign new URLs.'
        );
    }

    /**
     * @param  array<string, string>  $parameters
     */
    protected function toQuery(array $parameters): string
    {
        $parameters = array_filter($parameters, fn (string $value) => $value !== '');

        return implode('&', array_map(
            fn (string $name, string $value) => $name.'='.rawurlencode($value),
            array_keys($parameters),
            $parameters,
        ));
    }

    protected static function format(DateTimeInterface $date): string
    {
        return DateTimeImmutable::createFromInterface($date)
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s\Z');
    }
}
