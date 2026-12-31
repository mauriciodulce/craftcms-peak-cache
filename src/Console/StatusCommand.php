<?php

namespace MauricioDulce\PeakCache\Console;

use MauricioDulce\PeakCache\CacheStatus;
use MauricioDulce\PeakCache\Models\Page;

class StatusCommand extends Command
{
    protected $signature = 'peak-cache:status {--skipped : List the pages that were not saved, and why}';

    protected $description = 'Show how many pages are saved';

    public function handle(CacheStatus $status): int
    {
        $this->components->twoColumnDetail('Cache', $status->isEnabled() ? 'On' : 'Off');

        $this->table(['Site', 'Saved', 'In the queue', 'Not saved', 'Size'], array_map(
            fn (array $row): array => [$row['name'], $row['saved'], $row['queued'], $row['skipped'], $row['size']],
            $status->sites(),
        ));

        if ($this->option('skipped')) {
            Page::query()->whereNotNull('skipped')->orderBy('url')->each(
                fn (Page $page) => $this->components->twoColumnDetail($page->url, (string) $page->skipped?->label()),
            );
        }

        foreach ($status->recommendations() as $recommendation) {
            $this->components->warn($recommendation['text']);
        }

        return self::SUCCESS;
    }
}
