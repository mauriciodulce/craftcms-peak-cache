<?php

namespace MauricioDulce\PeakCache\Console;

use MauricioDulce\PeakCache\Refresher;

class RefreshCommand extends Command
{
    protected $signature = 'peak-cache:refresh
        {--site= : The handle of a site}
        {--url=* : A full URL, which can have *}
        {--tag=* : A cache tag}';

    protected $description = 'Refresh all the pages, or only some of them, with the refresh mode of the settings';

    public function handle(Refresher $refresher): int
    {
        $urls = $this->list('url');
        $tags = $this->list('tag');
        $siteId = $this->siteId();

        if ($siteId === false) {
            return self::FAILURE;
        }

        if ($siteId !== null && [...$urls, ...$tags] !== []) {
            $this->components->error('Use --site alone. A URL already belongs to a site, and a tag to all of them.');

            return self::FAILURE;
        }

        $count = $urls === [] && $tags === []
            ? $refresher->refreshAll($siteId)
            : ($urls === [] ? 0 : $refresher->refreshUrls($urls)) + ($tags === [] ? 0 : $refresher->refreshTags($tags));

        $this->components->info("Pages: {$count}. {$refresher->mode()->label()}.");

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function list(string $option): array
    {
        return array_values(array_filter(array_map(strval(...), (array) $this->option($option)), filled(...)));
    }
}
