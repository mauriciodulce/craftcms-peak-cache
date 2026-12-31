<?php

namespace MauricioDulce\PeakCache\Purgers;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Bus;
use MauricioDulce\PeakCache\Drivers;
use MauricioDulce\PeakCache\Jobs\GeneratePages;
use MauricioDulce\PeakCache\Jobs\PurgeProxy;
use MauricioDulce\PeakCache\Models\Page;

readonly class ProxyPurges
{
    public function __construct(private Drivers $drivers) {}

    /** @param list<string> $urls */
    public function urls(array $urls): void
    {
        if ($urls !== [] && $this->drivers->purger() !== null) {
            $this->dispatch(new PurgeProxy($urls));
        }
    }

    public function everything(?int $siteId = null): void
    {
        if ($this->drivers->purger() === null) {
            return;
        }

        if ($siteId === null) {
            $this->dispatch(new PurgeProxy(null));

            return;
        }

        Page::query()->where('siteId', $siteId)->select(['id', 'url'])->chunkById(500, fn (Collection $pages) => $this->urls(array_values($pages->map(fn (Page $page): string => $page->url)->all())));
    }

    /** Without the queue, for when the plugin is about to go. */
    public function everythingNow(): void
    {
        rescue(fn () => $this->drivers->purger()?->purgeEverything());
    }

    /** Without a worker it runs now, and an error only goes to the log. */
    private function dispatch(PurgeProxy $job): void
    {
        GeneratePages::hasWorker() ? Bus::dispatch($job->afterCommit()) : rescue(fn () => Bus::dispatchSync($job));
    }
}
