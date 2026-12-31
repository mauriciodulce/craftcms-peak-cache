<?php

namespace MauricioDulce\PeakCache\Console;

use MauricioDulce\PeakCache\Refresher;

class ClearCommand extends Command
{
    protected $signature = 'peak-cache:clear {--site= : The handle of a site} {--flush : Also forget the list of pages}';

    protected $description = 'Remove the cached pages';

    public function handle(Refresher $refresher): int
    {
        $siteId = $this->siteId();

        if ($siteId === false) {
            return self::FAILURE;
        }

        $this->option('flush') ? $refresher->flush($siteId) : $refresher->clear($siteId);
        $this->components->info('The cached pages were removed.');

        return self::SUCCESS;
    }
}
