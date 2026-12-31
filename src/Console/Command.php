<?php

namespace MauricioDulce\PeakCache\Console;

use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Console\Command as BaseCommand;
use MauricioDulce\PeakCache\Generation;
use MauricioDulce\PeakCache\Jobs\GeneratePages;
use MauricioDulce\PeakCache\Models\Page;

abstract class Command extends BaseCommand
{
    /** @return int|null|false The site of the option, null for all of them, or false when it does not exist. */
    protected function siteId(): int|null|false
    {
        $handle = $this->option('site');

        if (! is_string($handle) || $handle === '') {
            return null;
        }

        $site = Sites::getSiteByHandle($handle);

        if ($site === null) {
            $this->components->error("There is no site [{$handle}].");

            return false;
        }

        return (int) $site->id;
    }

    /** Leaves the pages to the queue, or generates them now. */
    protected function generate(): int
    {
        $total = Page::query()->queued()->count();

        if ($this->option('queue') && GeneratePages::hasWorker()) {
            GeneratePages::start();
            $this->components->info("Pages in the queue: {$total}.");

            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($total);

        while (Page::query()->queued()->exists()) {
            if (! app(Generation::class)->run(40, fn (int $done) => $bar->setProgress(min($total, $done)))) {
                $this->newLine();
                $this->components->warn('Another process is generating the pages.');

                return self::SUCCESS;
            }
        }

        $bar->finish();
        $this->newLine(2);

        $skipped = Page::query()->whereNotNull('skipped')->count();
        $this->components->info('Pages saved: '.Page::query()->cached()->count().'.');

        if ($skipped > 0) {
            $this->components->warn("Pages that were not saved: {$skipped}. Run `peak-cache:status --skipped` to see why.");
        }

        return self::SUCCESS;
    }
}
