<?php

namespace MauricioDulce\PeakCache\Listeners;

use CraftCms\Cms\Plugin\Events\PluginDisabling;
use CraftCms\Cms\ProjectConfig\Events\ConfigEvent;
use Illuminate\Foundation\Events\MaintenanceModeEnabled;
use MauricioDulce\PeakCache\Plugin;
use MauricioDulce\PeakCache\Purgers\ProxyPurges;
use MauricioDulce\PeakCache\Refresher;
use MauricioDulce\PeakCache\Settings;
use MauricioDulce\PeakCache\Storage\PageFiles;

class WatchSite
{
    /** @return array<class-string, string> */
    public function subscribe(): array
    {
        return [
            MaintenanceModeEnabled::class => 'close',
            PluginDisabling::class => 'disable',
        ];
    }

    /** The web server would keep serving the pages of a site that is offline. */
    public function close(): void
    {
        rescue(fn () => app(Refresher::class)->clear());
    }

    public function disable(PluginDisabling $event): void
    {
        if ($event->plugin instanceof Plugin) {
            app(PageFiles::class)->clear();
            app(ProxyPurges::class)->everythingNow();
        }
    }

    /** The pages of the folder before. Also when the settings arrive with a deploy. */
    public function settingsChanged(ConfigEvent $event): void
    {
        $old = $event->oldValue['folder'] ?? null;

        if (is_string($old) && $old !== ($event->newValue['folder'] ?? null) && preg_match(Settings::FOLDER, $old) === 1) {
            app(PageFiles::class)->clear($old);
        }
    }
}
