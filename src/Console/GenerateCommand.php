<?php

namespace MauricioDulce\PeakCache\Console;

use MauricioDulce\PeakCache\Refresher;
use MauricioDulce\PeakCache\Settings;

class GenerateCommand extends Command
{
    protected $signature = 'peak-cache:generate {--site= : The handle of a site} {--queue : Leave the work to the queue}';

    protected $description = 'Generate every page, replacing the saved ones';

    public function handle(Refresher $refresher, Settings $settings): int
    {
        $siteId = $this->siteId();

        if ($siteId === false) {
            return self::FAILURE;
        }

        if (! $settings->enabled) {
            $this->components->error('The cache is turned off.');

            return self::FAILURE;
        }

        $refresher->queue($siteId, start: false);

        return $this->generate();
    }
}
