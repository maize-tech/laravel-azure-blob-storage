<?php

use EnricoDeLazzari\BlobStorage\Credentials\SharedKeyCredentials;
use GuzzleHttp\Psr7\Request;

it('signs the canonical string with the account key', function () {
    $key = base64_encode('secret-key');
    $credentials = new SharedKeyCredentials('myaccount', $key);

    $request = new Request('PUT', 'https://myaccount.blob.core.windows.net/files/a%20b/c.txt?comp=block&blockid=YmxvY2s%3D', [
        'x-ms-date' => 'Fri, 27 Nov 2026 10:00:00 GMT',
        'x-ms-version' => '2024-11-04',
        'X-MS-Blob-Type' => 'BlockBlob',
        'Content-Type' => 'text/plain',
    ], 'hello');

    $signed = $credentials->authorize($request);

    $expectedStringToSign = implode("\n", [
        'PUT', '', '', '5', '', 'text/plain', '', '', '', '', '', '',
        'x-ms-blob-type:BlockBlob',
        'x-ms-date:Fri, 27 Nov 2026 10:00:00 GMT',
        'x-ms-version:2024-11-04',
        '/myaccount/files/a%20b/c.txt',
        'blockid:YmxvY2s=',
        'comp:block',
    ]);

    $expected = base64_encode(hash_hmac('sha256', $expectedStringToSign, 'secret-key', true));

    expect($signed->getHeaderLine('Authorization'))->toBe("SharedKey myaccount:{$expected}")
        ->and($signed->getHeaderLine('Content-Length'))->toBe('5');
});

it('leaves the content length empty for bodiless requests', function () {
    $credentials = new SharedKeyCredentials('myaccount', base64_encode('k'));

    $request = new Request('GET', 'https://myaccount.blob.core.windows.net/files', [
        'x-ms-date' => 'Fri, 27 Nov 2026 10:00:00 GMT',
    ]);

    $expectedStringToSign = "GET\n\n\n\n\n\n\n\n\n\n\n\nx-ms-date:Fri, 27 Nov 2026 10:00:00 GMT\n/myaccount/files";

    expect($credentials->authorize($request)->getHeaderLine('Authorization'))
        ->toBe('SharedKey myaccount:'.base64_encode(hash_hmac('sha256', $expectedStringToSign, 'k', true)));
});
