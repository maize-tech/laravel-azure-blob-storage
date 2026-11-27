<?php

namespace EnricoDeLazzari\BlobStorage\Data;

use DateTimeImmutable;

final readonly class UserDelegationKey
{
    public function __construct(
        public string $signedObjectId,
        public string $signedTenantId,
        public DateTimeImmutable $signedStart,
        public DateTimeImmutable $signedExpiry,
        public string $signedService,
        public string $signedVersion,
        public string $value,
    ) {}

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'signed_oid' => $this->signedObjectId,
            'signed_tid' => $this->signedTenantId,
            'signed_start' => $this->signedStart->format(DATE_ATOM),
            'signed_expiry' => $this->signedExpiry->format(DATE_ATOM),
            'signed_service' => $this->signedService,
            'signed_version' => $this->signedVersion,
            'value' => $this->value,
        ];
    }

    /**
     * @param  array<string, string>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            signedObjectId: $data['signed_oid'],
            signedTenantId: $data['signed_tid'],
            signedStart: new DateTimeImmutable($data['signed_start']),
            signedExpiry: new DateTimeImmutable($data['signed_expiry']),
            signedService: $data['signed_service'],
            signedVersion: $data['signed_version'],
            value: $data['value'],
        );
    }
}
