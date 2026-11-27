<?php

namespace EnricoDeLazzari\BlobStorage\Services;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use EnricoDeLazzari\BlobStorage\Data\UserDelegationKey;
use EnricoDeLazzari\BlobStorage\Exceptions\BlobStorageException;
use Illuminate\Contracts\Cache\Repository;

/**
 * Fetches and caches user delegation keys, so that generating temporary URLs with
 * Microsoft Entra ID credentials does not require a round trip on every call.
 */
class UserDelegationKeyProvider
{
    /**
     * Azure allows user delegation keys valid for at most 7 days.
     */
    public const string MAX_VALIDITY = 'P7D';

    public function __construct(
        protected readonly BlobStorageClient $client,
        protected readonly Repository $cache,
        protected readonly string $cacheKeyPrefix,
    ) {}

    public function getKey(DateTimeInterface $mustBeValidUntil): UserDelegationKey
    {
        $cached = $this->cache->get($this->cacheKey());

        if (is_array($cached)) {
            $key = UserDelegationKey::fromArray($cached);

            if ($key->signedExpiry >= $mustBeValidUntil) {
                return $key;
            }
        }

        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
        $expiry = $now->add(new DateInterval(self::MAX_VALIDITY))->sub(new DateInterval('PT5M'));

        if ($mustBeValidUntil > $expiry) {
            throw new BlobStorageException(
                'Temporary URLs signed with Microsoft Entra ID credentials (user delegation SAS) cannot be valid for more than 7 days.'
            );
        }

        $key = $this->client->getUserDelegationKey($now->sub(new DateInterval('PT5M')), $expiry);

        // Keep the key until one hour before it expires.
        $this->cache->put(
            $this->cacheKey(),
            $key->toArray(),
            max(1, $key->signedExpiry->getTimestamp() - $now->getTimestamp() - 3600),
        );

        return $key;
    }

    public function forget(): void
    {
        $this->cache->forget($this->cacheKey());
    }

    protected function cacheKey(): string
    {
        return 'blob-storage:user-delegation-key:'.$this->cacheKeyPrefix;
    }
}
