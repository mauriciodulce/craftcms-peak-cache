<?php

namespace MauricioDulce\PeakCache\Jobs;

use CraftCms\Cms\Queue\Job;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Bus;
use MauricioDulce\PeakCache\Generation;
use MauricioDulce\PeakCache\Models\Page;

class GeneratePages extends Job implements ShouldBeUniqueUntilProcessing
{
    /** Under `retry_after`, when another worker gets the job: 90 seconds in a new Laravel site. */
    public int $timeout = 85;

    public int $tries = 1;

    public int $uniqueFor = 300;

    private const int SECONDS = 40;

    public static function hasWorker(): bool
    {
        $connection = config('queue.default');

        return ! in_array(config("queue.connections.{$connection}.driver"), [null, 'sync', 'null', 'deferred', 'background'], true);
    }

    public static function start(): void
    {
        if (self::hasWorker() && Page::query()->where(fn (Builder $query) => $query->whereNotNull('dateQueued')->orWhereNotNull('dateClaimed'))->exists()) {
            Bus::dispatch(new self()->afterCommit());
        }
    }

    protected function defaultDescription(): string
    {
        return 'Generating cached pages';
    }

    public function handle(Generation $generation): void
    {
        $ran = $generation->run(self::SECONDS, fn (int $done, int $left) => $this->setProgress(
            max(0, min(100, intdiv(100 * $done, max(1, $done + $left)))),
            "{$done} / ".($done + $left),
        ));

        // After the lock is free: a job that found it taken left its pages to this one.
        if ($ran) {
            self::start();
        }
    }
}
