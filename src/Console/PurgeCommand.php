<?php

namespace MauricioDulce\PeakCache\Console;

use MauricioDulce\PeakCache\Drivers;
use MauricioDulce\PeakCache\Purgers\ProxyPurges;
use Throwable;

class PurgeCommand extends Command
{
    protected $signature = 'peak-cache:purge {--site= : The handle of a site} {--test : Only check the credentials}';

    protected $description = 'Empty the proxy in front of the site';

    public function handle(Drivers $drivers, ProxyPurges $purges): int
    {
        $purger = $drivers->purger();
        $siteId = $this->siteId();

        if ($siteId === false) {
            return self::FAILURE;
        }

        if ($purger === null) {
            $this->components->error('The settings do not have a proxy.');

            return self::FAILURE;
        }

        try {
            match (true) {
                (bool) $this->option('test') => $purger->test(),
                $siteId === null => $purger->purgeEverything(),
                default => $purges->everything($siteId),
            };
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info($this->option('test') ? 'The credentials work.' : 'The proxy accepted it.');

        return self::SUCCESS;
    }
}
