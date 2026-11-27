<?php

namespace EnricoDeLazzari\BlobStorage;

use EnricoDeLazzari\BlobStorage\Exceptions\InvalidConfiguration;

/**
 * Normalized view of an "azure-blob" disk configuration.
 */
final readonly class BlobStorageConfig
{
    public const string AUTH_SHARED_KEY = 'shared_key';

    public const string AUTH_SAS = 'sas';

    public const string AUTH_ENTRA_ID = 'entra_id';

    public function __construct(
        public string $accountName,
        public string $container,
        public string $endpoint,
        public string $auth,
        public ?string $accountKey = null,
        public ?string $sasToken = null,
        public ?string $tenantId = null,
        public ?string $clientId = null,
        public ?string $clientSecret = null,
        public string $authorityHost = 'https://login.microsoftonline.com',
        public string $root = '',
        public int $uploadChunkSize = 8 * 1024 * 1024,
        public int $timeout = 60,
        public int $connectTimeout = 10,
        public ?string $cacheStore = null,
    ) {}

    /**
     * @param  array<string, mixed>  $config
     */
    public static function fromArray(array $config): self
    {
        $connectionString = self::parseConnectionString((string) ($config['connection_string'] ?? ''));

        $accountName = self::value($config, 'account') ?? $connectionString['AccountName'] ?? null;
        $accountKey = self::value($config, 'key') ?? $connectionString['AccountKey'] ?? null;
        $sasToken = self::value($config, 'sas_token') ?? $connectionString['SharedAccessSignature'] ?? null;
        $endpoint = self::value($config, 'endpoint') ?? $connectionString['BlobEndpoint'] ?? null;
        $container = self::value($config, 'container');

        $tenantId = self::value($config, 'tenant_id');
        $clientId = self::value($config, 'client_id');
        $clientSecret = self::value($config, 'client_secret');

        if ($container === null) {
            throw InvalidConfiguration::missing('container');
        }

        if ($accountName === null && $endpoint !== null) {
            $accountName = self::accountNameFromEndpoint($endpoint);
        }

        if ($accountName === null) {
            throw InvalidConfiguration::missing('account');
        }

        if ($endpoint === null) {
            $protocol = $connectionString['DefaultEndpointsProtocol'] ?? 'https';
            $suffix = $connectionString['EndpointSuffix'] ?? 'core.windows.net';
            $endpoint = "{$protocol}://{$accountName}.blob.{$suffix}";
        }

        $auth = self::value($config, 'auth') ?? match (true) {
            $accountKey !== null => self::AUTH_SHARED_KEY,
            $sasToken !== null => self::AUTH_SAS,
            $tenantId !== null || $clientId !== null || $clientSecret !== null => self::AUTH_ENTRA_ID,
            default => throw InvalidConfiguration::missingCredentials(),
        };

        match ($auth) {
            self::AUTH_SHARED_KEY => $accountKey ?? throw InvalidConfiguration::missing('key'),
            self::AUTH_SAS => $sasToken ?? throw InvalidConfiguration::missing('sas_token'),
            self::AUTH_ENTRA_ID => [
                $tenantId ?? throw InvalidConfiguration::missing('tenant_id'),
                $clientId ?? throw InvalidConfiguration::missing('client_id'),
                $clientSecret ?? throw InvalidConfiguration::missing('client_secret'),
            ],
            default => throw new InvalidConfiguration(
                "Unsupported Azure Blob Storage auth [{$auth}]. Use one of: shared_key, sas, entra_id."
            ),
        };

        return new self(
            accountName: $accountName,
            container: $container,
            endpoint: rtrim($endpoint, '/'),
            auth: $auth,
            accountKey: $accountKey,
            sasToken: $sasToken,
            tenantId: $tenantId,
            clientId: $clientId,
            clientSecret: $clientSecret,
            authorityHost: self::value($config, 'authority_host') ?? 'https://login.microsoftonline.com',
            root: trim((string) ($config['root'] ?? ''), '/'),
            uploadChunkSize: (int) ($config['upload_chunk_size'] ?? 8 * 1024 * 1024),
            timeout: (int) ($config['timeout'] ?? 60),
            connectTimeout: (int) ($config['connect_timeout'] ?? 10),
            cacheStore: self::value($config, 'cache_store'),
        );
    }

    /**
     * Parse an Azure Storage connection string ("Key=Value;Key=Value").
     *
     * @return array<string, string>
     */
    public static function parseConnectionString(string $connectionString): array
    {
        $connectionString = trim($connectionString);

        if ($connectionString === '') {
            return [];
        }

        $values = [];

        foreach (explode(';', $connectionString) as $segment) {
            if (trim($segment) === '') {
                continue;
            }

            if (! str_contains($segment, '=')) {
                throw InvalidConfiguration::invalidConnectionString("segment [{$segment}] is not a key=value pair.");
            }

            [$key, $value] = explode('=', $segment, 2);

            $values[trim($key)] = trim($value);
        }

        if (($values['UseDevelopmentStorage'] ?? null) === 'true') {
            throw InvalidConfiguration::invalidConnectionString(
                'UseDevelopmentStorage is not supported, set the Azurite account, key and endpoint explicitly.'
            );
        }

        return $values;
    }

    /**
     * Extract the account name from either a "https://{account}.blob.core.windows.net"
     * or a path-style "http://127.0.0.1:10000/{account}" (Azurite) endpoint.
     */
    private static function accountNameFromEndpoint(string $endpoint): ?string
    {
        $host = (string) parse_url($endpoint, PHP_URL_HOST);
        $path = trim((string) parse_url($endpoint, PHP_URL_PATH), '/');

        if ($path !== '') {
            return explode('/', $path)[0];
        }

        if ($host !== '' && filter_var($host, FILTER_VALIDATE_IP) === false && str_contains($host, '.')) {
            return explode('.', $host)[0];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private static function value(array $config, string $key): ?string
    {
        $value = $config[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
