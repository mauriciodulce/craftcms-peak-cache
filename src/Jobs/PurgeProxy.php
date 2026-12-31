<?php

namespace MauricioDulce\PeakCache\Jobs;

use CraftCms\Cms\Queue\Job;
use MauricioDulce\PeakCache\Drivers;

class PurgeProxy extends Job
{
    public int $timeout = 60;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    /** @param list<string>|null $urls Null for everything. */
    public function __construct(public ?array $urls)
    {
        parent::__construct();
    }

    protected function defaultDescription(): string
    {
        return 'Purging the proxy cache';
    }

    public function handle(Drivers $drivers): void
    {
        $purger = $drivers->purger();

        $this->urls === null ? $purger?->purgeEverything() : $purger?->purge($this->urls);
    }
}
