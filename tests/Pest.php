<?php

use EnricoDeLazzari\BlobStorage\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

/**
 * The Azurite endpoint used by the integration tests, or null when it is not reachable.
 */
function azuriteEndpoint(): ?string
{
    static $endpoint = false;

    if ($endpoint !== false) {
        return $endpoint;
    }

    $url = getenv('AZURITE_BLOB_ENDPOINT') ?: 'http://127.0.0.1:10000/devstoreaccount1';
    $parts = parse_url($url);

    $socket = @fsockopen($parts['host'] ?? '127.0.0.1', $parts['port'] ?? 10000, $errno, $errstr, 0.5);

    if ($socket === false) {
        return $endpoint = null;
    }

    fclose($socket);

    return $endpoint = $url;
}
