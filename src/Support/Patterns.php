<?php

namespace MauricioDulce\PeakCache\Support;

use Illuminate\Support\Str;
use MauricioDulce\PeakCache\Data\PageUrl;
use MauricioDulce\PeakCache\Settings;

final class Patterns
{
    public static function allow(PageUrl $page, Settings $settings): bool
    {
        return ! self::match($page, $settings->excluded)
            && ($settings->included === [] || self::match($page, $settings->included));
    }

    /** @param list<array{site?: string, pattern?: string}> $rows */
    private static function match(PageUrl $page, array $rows): bool
    {
        return array_any($rows, fn (array $row): bool => in_array($row['site'] ?? '', ['', $page->site->uid], true)
            && Str::is(trim($row['pattern'] ?? '', '/'), $page->uri(), true));
    }
}
