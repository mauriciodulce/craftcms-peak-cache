<?php

namespace MauricioDulce\PeakCache\Listeners;

use CraftCms\Cms\Cache\Events\CacheTagsInvalidated;
use CraftCms\Cms\ProjectConfig\Events\ItemAdded;
use CraftCms\Cms\ProjectConfig\Events\ItemRemoved;
use CraftCms\Cms\ProjectConfig\Events\ItemUpdated;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Foundation\Events\Terminating;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use MauricioDulce\PeakCache\PendingChanges;

class WatchChanges
{
    /** What can change any page: a section, the site being offline, or the settings of another plugin. */
    private const array PATHS = [
        ProjectConfig::PATH_ENTRY_TYPES,
        ProjectConfig::PATH_FIELDS,
        ProjectConfig::PATH_IMAGE_TRANSFORMS,
        ProjectConfig::PATH_PLUGINS,
        ProjectConfig::PATH_ROUTES,
        ProjectConfig::PATH_SECTIONS,
        ProjectConfig::PATH_SITES,
        ProjectConfig::PATH_SITE_GROUPS,
        ProjectConfig::PATH_SYSTEM,
        ProjectConfig::PATH_VOLUMES,
    ];

    private static bool $watchesShutdown = false;

    /** @return array<class-string, string> */
    public function subscribe(): array
    {
        return [
            CacheTagsInvalidated::class => 'collect',
            ItemAdded::class => 'collectConfig',
            ItemUpdated::class => 'collectConfig',
            ItemRemoved::class => 'collectConfig',
            // Before the response leaves, so the person who saved sees the change at once.
            RequestHandled::class => 'flush',
            Terminating::class => 'flush',
            JobProcessed::class => 'flush',
            JobExceptionOccurred::class => 'flush',
            ScheduledTaskFinished::class => 'flush',
            CommandFinished::class => 'flush',
        ];
    }

    public function collect(CacheTagsInvalidated $event): void
    {
        $this->watchShutdown();
        app(PendingChanges::class)->add($event);
    }

    public function collectConfig(ItemAdded|ItemUpdated|ItemRemoved $event): void
    {
        if (in_array(explode('.', $event->path)[0], self::PATHS, true)) {
            $this->watchShutdown();
            app(PendingChanges::class)->addEverything();
        }
    }

    public function flush(): void
    {
        app(PendingChanges::class)->flush();
    }

    /** Code that ends with `exit` skips the events above. */
    private function watchShutdown(): void
    {
        if (self::$watchesShutdown) {
            return;
        }

        self::$watchesShutdown = true;
        register_shutdown_function(static fn () => rescue(static fn () => app(PendingChanges::class)->flush(), report: false));
    }
}
