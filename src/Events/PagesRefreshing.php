<?php

namespace MauricioDulce\PeakCache\Events;

/** Before some pages are removed or queued. */
class PagesRefreshing
{
    /** @param list<string> $urls */
    public function __construct(public readonly array $urls) {}
}
