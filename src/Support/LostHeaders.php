<?php

namespace MauricioDulce\PeakCache\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** The headers that a saved page would lose, because the web server only has its file. */
final class LostHeaders
{
    private const string SEEN = 'peak-cache:lost-headers';

    private const array HARMLESS = [
        'accept-ranges', 'age', 'cache-control', 'content-length', 'content-type', 'date', 'etag', 'expires', 'last-modified', 'pragma',
        'server', 'server-timing', 'x-debug-*', 'x-peak-cache', 'x-powered-by', 'x-ratelimit-*',
    ];

    /**
     * @param  list<string>  $accepted  Those that the site says it can lose.
     * @return list<string>
     */
    public static function of(Response $response, array $accepted): array
    {
        $harmless = [...self::HARMLESS, ...array_map(strtolower(...), $accepted)];
        // The compressed copies vary by encoding themselves, and nobody shares a saved page with another origin.
        $harmless = array_diff(array_map(strtolower(...), $response->getVary()), ['accept-encoding', 'origin']) === [] ? [...$harmless, 'vary'] : $harmless;

        return array_values(array_filter(
            array_map(strval(...), array_keys($response->headers->allPreserveCaseWithoutCookies())),
            fn (string $name): bool => ! Str::is($harmless, strtolower($name)),
        ));
    }

    /** @param list<string> $names */
    public static function remember(array $names): void
    {
        Cache::put(self::SEEN, $names, now()->addDay());
    }

    /** @return list<string> */
    public static function seen(): array
    {
        $names = Cache::get(self::SEEN);

        return is_array($names) ? array_values(array_map(strval(...), $names)) : [];
    }
}
