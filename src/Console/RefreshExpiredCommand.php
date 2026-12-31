<?php

namespace MauricioDulce\PeakCache\Console;

use MauricioDulce\PeakCache\CacheStatus;
use MauricioDulce\PeakCache\Changes;
use MauricioDulce\PeakCache\Jobs\GeneratePages;
use MauricioDulce\PeakCache\Refresher;

class RefreshExpiredCommand extends Command
{
    protected $signature = 'peak-cache:refresh-expired';

    protected $description = 'Refresh the pages whose content expired. The scheduler runs it every minute';

    public function handle(Refresher $refresher, Changes $changes): int
    {
        CacheStatus::schedulerRan();
        $refresher->retryRemovals();
        $count = $refresher->refreshExpired();
        $late = $refresher->removeLate();
        $changes->prune();
        GeneratePages::start();

        $this->components->info("Pages that had expired: {$count}.");

        if ($late > 0) {
            $this->components->warn("Old pages removed because the queue did not refresh them: {$late}.");
        }

        return self::SUCCESS;
    }
}
