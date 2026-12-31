<?php

namespace MauricioDulce\PeakCache\Console;

use MauricioDulce\PeakCache\Refresher;
use MauricioDulce\PeakCache\Settings;

class DeployCommand extends Command
{
    protected $signature = 'peak-cache:deploy {--queue : Leave the work to the queue}';

    protected $description = 'Remove every page made by the previous version of the site, and generate them again';

    public function handle(Refresher $refresher, Settings $settings): int
    {
        // Also when it is off: a file from before would still be served.
        $refresher->clear();

        if (! $settings->enabled) {
            $this->components->info('The cache is turned off, so its pages were only removed.');

            return self::SUCCESS;
        }

        $refresher->queue(start: false);

        return $this->generate();
    }
}
