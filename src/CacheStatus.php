<?php

namespace MauricioDulce\PeakCache;

use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use MauricioDulce\PeakCache\Enums\RefreshMode;
use MauricioDulce\PeakCache\Enums\SkipReason;
use MauricioDulce\PeakCache\Jobs\GeneratePages;
use MauricioDulce\PeakCache\Models\Page;
use MauricioDulce\PeakCache\Storage\PageFiles;
use MauricioDulce\PeakCache\Support\LostHeaders;

readonly class CacheStatus
{
    private const string SCHEDULER = 'peak-cache:scheduler';

    private const string PHP_HIT = 'peak-cache:php-hit';

    public function __construct(
        private Settings $settings,
        private PageUrls $urls,
        private PageFiles $files,
    ) {}

    public static function schedulerRan(): void
    {
        Cache::put(self::SCHEDULER, true, now()->addMinutes(10));
    }

    /** With the rules of the web server, these requests never get here. */
    public static function phpAnswered(): void
    {
        Cache::add(self::PHP_HIT, true, now()->addHour());
    }

    public function isEnabled(): bool
    {
        return $this->settings->enabled;
    }

    /** @return list<array{id: int, name: string, saved: int, queued: int, skipped: int, size: string}> */
    public function sites(): array
    {
        $pages = Page::query()->toBase()->groupBy('siteId');
        $saved = $pages->clone()->whereNotNull('dateCached')->selectRaw('count(*) as total')->addSelect('siteId')->pluck('total', 'siteId');
        $queued = $pages->clone()->whereNotNull('dateQueued')->selectRaw('count(*) as total')->addSelect('siteId')->pluck('total', 'siteId');
        $skipped = $pages->clone()->whereNotNull('skipped')->selectRaw('count(*) as total')->addSelect('siteId')->pluck('total', 'siteId');
        $size = $pages->clone()->selectRaw('sum(size) as total')->addSelect('siteId')->pluck('total', 'siteId');

        return array_values(Sites::getAllSites(true)->map(fn (Site $site): array => [
            'id' => (int) $site->id,
            'name' => $site->getName(),
            'saved' => (int) ($saved[$site->id] ?? 0),
            'queued' => (int) ($queued[$site->id] ?? 0),
            'skipped' => (int) ($skipped[$site->id] ?? 0),
            'size' => (string) Number::fileSize((int) ($size[$site->id] ?? 0), 1),
        ])->all());
    }

    /** @return list<array{id: string, important: bool, text: string}> */
    public function recommendations(): array
    {
        if (! $this->settings->enabled) {
            return [['id' => 'off', 'important' => true, 'text' => 'The cache is turned off. Turn it on in the settings of the plugin.']];
        }

        $worker = GeneratePages::hasWorker();
        $lost = LostHeaders::seen();
        $unreachable = Page::query()->where('skipped', SkipReason::Unreachable->value)->count();
        $broad = DB::table(Page::TAGS_TABLE)->where('tag', 'element::'.Entry::class.'::*')->count();
        $cacheable = array_map(fn (Site $site): ?int => $site->id, $this->urls->sites());
        $left = Sites::getAllSites(false)->filter(fn (Site $site): bool => $site->hasUrls && ! in_array($site->id, $cacheable, true));

        $checks = [
            ['folder', true, ! $this->files->isWritable(), 'PHP cannot write in the cache folder.'],
            ['sites', true, $left->isNotEmpty(), 'These sites are not cached, because their base URL is not absolute or only differs in its port from another: '.$left->map(fn (Site $site): string => $site->getName())->implode(', ').'.'],
            ['scheduler', true, ! Cache::has(self::SCHEDULER), 'The scheduler has not run in the last 10 minutes. Without it, pages do not change when an entry goes live or expires.'],
            ['worker', false, ! $worker && $this->settings->refreshMode() !== RefreshMode::Clear, 'The queue has no worker (`sync`). Changed pages are removed, and saved again on their next visit.'],
            ['late', true, $worker && ! Generation::isAlive() && Page::query()->waitingSince(now('UTC')->subMinutes(Refresher::LATE))->exists(), 'There are pages that have waited for the queue for a long time. Check that a worker is running.'],
            ['unreachable', true, $unreachable > 0, "Pages that did not respond when they were generated: {$unreachable}. If the site cannot reach its own address, choose the generator that uses a PHP process."],
            ['rules', false, Cache::has(self::PHP_HIT), 'PHP answered saved pages in the last hour. Add the rules for your web server to serve them without PHP.'],
            ['proxy', true, $this->lacksPurgerSecret(), 'The Cloudflare token is not in its environment variable, so the proxy keeps old pages.'],
            ['brotli', false, $this->settings->brotli && ! PageFiles::hasBrotli(), 'Brotli copies are on, but PHP does not have the brotli extension.'],
            ['headers', true, $lost !== [], 'Pages are not saved because they have headers that a file cannot send: '.implode(', ', $lost).'. Send them from the web server, and list them in the settings.'],
            ['limit', true, $this->reachedLimit(), 'A site reached its maximum number of pages, so new ones are not saved.'],
            ['any-entry', false, $broad > 0, "Pages that change with any entry: {$broad}. A query on them does not say its section. Give a section to every entry query of the templates, also to `getChildren()`."],
            ['debug', false, (bool) config('app.debug'), 'The debug mode is on. Its bars and messages could be saved with the pages.'],
        ];

        return array_values(array_map(
            fn (array $check): array => ['id' => $check[0], 'important' => $check[1], 'text' => $check[3]],
            array_filter($checks, fn (array $check): bool => $check[2]),
        ));
    }

    private function lacksPurgerSecret(): bool
    {
        return $this->settings->purger === 'cloudflare' && Settings::secret($this->settings->cloudflareToken) === null;
    }

    private function reachedLimit(): bool
    {
        return Page::query()->cached()->toBase()->select('siteId')->groupBy('siteId')->havingRaw('count(*) >= ?', [$this->settings->maxPages])->exists();
    }
}
