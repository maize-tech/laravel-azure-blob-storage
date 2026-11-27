<?php

use EnricoDeLazzari\BlobStorage\Credentials\Credentials;
use EnricoDeLazzari\BlobStorage\Credentials\QueryString;
use EnricoDeLazzari\BlobStorage\Saloon\Requests\BlobPath;
use Saloon\Http\Request;

arch('it will not use debugging functions')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->each->not->toBeUsed();

arch('requests are Saloon requests')
    ->expect('EnricoDeLazzari\BlobStorage\Saloon\Requests')
    ->classes()
    ->toExtend(Request::class)
    ->ignoring(BlobPath::class);

arch('credentials implement the contract')
    ->expect('EnricoDeLazzari\BlobStorage\Credentials')
    ->classes()
    ->toImplement(Credentials::class)
    ->ignoring([
        Credentials::class,
        QueryString::class,
    ]);
