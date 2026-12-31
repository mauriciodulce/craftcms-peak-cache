<?php

namespace MauricioDulce\PeakCache;

use Illuminate\Http\Request;
use MauricioDulce\PeakCache\Data\PageUrl;

/** Proves that a request comes from the generator, which skips the saved page and waits for the images. */
final class GenerationToken
{
    public const string HEADER = 'X-Peak-Cache-Refresh';

    public static function for(string $url): string
    {
        return hash_hmac('sha256', "peak-cache:{$url}", (string) config('app.key'));
    }

    public static function isValid(Request $request, PageUrl $page): bool
    {
        $token = $request->headers->get(self::HEADER);

        return is_string($token) && hash_equals(self::for($page->url()), $token);
    }
}
