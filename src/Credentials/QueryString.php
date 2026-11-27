<?php

namespace EnricoDeLazzari\BlobStorage\Credentials;

/**
 * @internal
 */
final class QueryString
{
    /**
     * Parse a query string preserving repeated keys, decoding names and values.
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function parse(string $query): array
    {
        if ($query === '') {
            return [];
        }

        $pairs = [];

        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }

            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');

            $pairs[] = [urldecode($name), urldecode($value)];
        }

        return $pairs;
    }

    /**
     * Build an RFC 3986 encoded query string.
     *
     * @param  list<array{0: string, 1: string}>  $pairs
     */
    public static function build(array $pairs): string
    {
        return implode('&', array_map(
            fn (array $pair) => rawurlencode($pair[0]).'='.rawurlencode($pair[1]),
            $pairs,
        ));
    }
}
