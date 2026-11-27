<?php

namespace EnricoDeLazzari\BlobStorage\Saloon\Requests;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasStringBody;

/**
 * Requires Microsoft Entra ID authorization.
 *
 * @see https://learn.microsoft.com/rest/api/storageservices/get-user-delegation-key
 */
class GetUserDelegationKey extends Request implements HasBody
{
    use HasStringBody;

    protected Method $method = Method::POST;

    public function __construct(
        protected readonly DateTimeInterface $start,
        protected readonly DateTimeInterface $expiry,
    ) {}

    public function resolveEndpoint(): string
    {
        return '/';
    }

    protected function defaultQuery(): array
    {
        return [
            'restype' => 'service',
            'comp' => 'userdelegationkey',
        ];
    }

    protected function defaultHeaders(): array
    {
        return ['Content-Type' => 'application/xml'];
    }

    protected function defaultBody(): string
    {
        return '<?xml version="1.0" encoding="utf-8"?><KeyInfo>'
            .'<Start>'.self::utc($this->start).'</Start>'
            .'<Expiry>'.self::utc($this->expiry).'</Expiry>'
            .'</KeyInfo>';
    }

    private static function utc(DateTimeInterface $date): string
    {
        return DateTimeImmutable::createFromInterface($date)
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:s\Z');
    }
}
