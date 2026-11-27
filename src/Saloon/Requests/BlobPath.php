<?php

namespace EnricoDeLazzari\BlobStorage\Saloon\Requests;

/**
 * @internal
 */
final class BlobPath
{
    /**
     * Build the URL-encoded "/{container}/{blob}" path of a blob.
     */
    public static function encode(string $container, string $blob = ''): string
    {
        $path = '/'.rawurlencode($container);

        if ($blob === '') {
            return $path;
        }

        return $path.'/'.implode('/', array_map('rawurlencode', explode('/', $blob)));
    }
}
