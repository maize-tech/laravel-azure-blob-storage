<?php

use Maize\BlobStorage\Credentials\Credentials;
use Maize\BlobStorage\Credentials\QueryString;
use Maize\BlobStorage\Saloon\Requests\BlobPath;
use Saloon\Http\Request;

arch('it will not use debugging functions')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->each->not->toBeUsed();

arch('requests are Saloon requests')
    ->expect('Maize\BlobStorage\Saloon\Requests')
    ->classes()
    ->toExtend(Request::class)
    ->ignoring(BlobPath::class);

arch('credentials implement the contract')
    ->expect('Maize\BlobStorage\Credentials')
    ->classes()
    ->toImplement(Credentials::class)
    ->ignoring([
        Credentials::class,
        QueryString::class,
    ]);
