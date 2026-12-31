<?php

namespace MauricioDulce\PeakCache\Events;

/** After every page of a site, or of all of them, was removed. */
class CacheCleared
{
    public function __construct(public readonly ?int $siteId) {}
}
