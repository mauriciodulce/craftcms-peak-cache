<?php

namespace MauricioDulce\PeakCache\Events;

use MauricioDulce\PeakCache\Models\Page;

class PageSaved
{
    public function __construct(public readonly Page $page) {}
}
