<?php

namespace MauricioDulce\PeakCache;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use MauricioDulce\PeakCache\Enums\RefreshMode;
use MauricioDulce\PeakCache\Events\CacheCleared;
use MauricioDulce\PeakCache\Events\PagesRefreshing;
use MauricioDulce\PeakCache\Jobs\GeneratePages;
use MauricioDulce\PeakCache\Models\Page;
use MauricioDulce\PeakCache\Purgers\ProxyPurges;

readonly class Refresher
{
    private const int CHUNK = 200;

    /** Minutes. */
    public const int LATE = 15;

    public function __construct(
        private Settings $settings,
        private Changes $changes,
        private PageRemoval $removal,
        private SitePages $sitePages,
        private ProxyPurges $purges,
    ) {}

    /** Without a worker, the person who saves would wait for every page. */
    public function mode(): RefreshMode
    {
        return $this->settings->enabled && GeneratePages::hasWorker() ? $this->settings->refreshMode() : RefreshMode::Clear;
    }

    /**
     * @param  list<string>  $tags
     * @return int The pages that have one of the tags.
     */
    public function refreshTags(array $tags): int
    {
        $tags = Changes::normalizeAll($tags);
        $this->changes->record($tags);
        $count = 0;

        foreach (array_chunk($tags, 500) as $chunk) {
            $count += $this->refresh(fn (Builder $query): Builder => $query->whereIn(
                'id',
                DB::table(Page::TAGS_TABLE)->select('pageId')->whereIn('tag', $chunk),
            ));
        }

        return $count;
    }

    /**
     * @param  list<string>  $urls  Each one can have `*`.
     */
    public function refreshUrls(array $urls): int
    {
        $count = 0;

        foreach ($urls as $url) {
            $pattern = str_replace(['!', '%', '_', '*'], ['!!', '!%', '!_', '%'], $url);
            $count += $this->refresh(fn (Builder $query): Builder => $query->whereRaw("url like ? escape '!'", [$pattern]), announce: true);
        }

        return $count;
    }

    public function refreshPage(Page $page): int
    {
        return $this->refresh(fn (Builder $query): Builder => $query->whereKey($page->id), announce: true);
    }

    public function refreshExpired(): int
    {
        return $this->refresh(fn (Builder $query): Builder => $query->cached()->where('dateExpires', '<=', now('UTC')));
    }

    /** Tries again with the files that could not be deleted before. */
    public function retryRemovals(): void
    {
        $this->removal->retry();
    }

    /** Old pages that the queue should have replaced by now. Without a worker they would stay forever. */
    public function removeLate(): int
    {
        if (Generation::isAlive()) {
            return 0;
        }

        $late = Page::query()->cached()->waitingSince(now('UTC')->subMinutes(self::LATE));
        $urls = array_values($late->get(['url'])->map(fn (Page $page): string => $page->url)->all());
        $this->removal->remove($late);
        $this->purges->urls($urls);

        return count($urls);
    }

    /** Removes the files. The list of pages stays, so they can be generated again. */
    public function clear(?int $siteId = null): void
    {
        $this->changes->record([$siteId === null ? Changes::EVERYTHING : Changes::site($siteId)]);

        try {
            $siteId === null ? $this->removal->removeEverything() : $this->removal->remove($this->pages($siteId)->cached());
        } finally {
            $this->purges->everything($siteId);
        }

        event(new CacheCleared($siteId));
    }

    /** Also forgets which pages there were. */
    public function flush(?int $siteId = null): void
    {
        $this->clear($siteId);
        // One that still has its file has to stay, so it can be tried again.
        $this->pages($siteId)->whereNull('dateCached')->delete();
    }

    /** @return int The pages in the queue. */
    public function queue(?int $siteId = null, bool $start = true): int
    {
        $this->sitePages->discover($siteId);
        $this->enqueue($this->pages($siteId));
        $count = $this->pages($siteId)->queued()->count();

        if ($start) {
            GeneratePages::start();
        }

        return $count;
    }

    /** By the refresh mode of the settings. */
    public function refreshAll(?int $siteId = null): int
    {
        $mode = $this->mode();

        if ($mode === RefreshMode::KeepAndGenerate) {
            $this->changes->record([$siteId === null ? Changes::EVERYTHING : Changes::site($siteId)]);
        } else {
            $this->clear($siteId);
        }

        return $mode === RefreshMode::Clear ? $this->pages($siteId)->count() : $this->queue($siteId);
    }

    /** After a change that can close the site or move its pages: here an old page is never kept. */
    public function rebuild(): void
    {
        $this->clear();

        if ($this->mode() !== RefreshMode::Clear) {
            $this->queue();
        }
    }

    /** @param Closure(Builder<Page>): Builder<Page> $filter */
    private function refresh(Closure $filter, bool $announce = false): int
    {
        $mode = $this->mode();
        $count = 0;

        $filter(Page::query())->chunkById(self::CHUNK, function (Collection $pages) use ($mode, $announce, &$count): void {
            $urls = array_values($pages->map(fn (Page $page): string => $page->url)->all());
            event(new PagesRefreshing($urls));

            if ($announce) {
                $this->changes->record(array_values($pages->map(fn (Page $page): string => Changes::page($page->hash))->all()));
            }

            if ($mode !== RefreshMode::Clear) {
                $this->enqueue(Page::query()->whereKey($pages->modelKeys()));
            }

            if ($mode !== RefreshMode::KeepAndGenerate) {
                $this->removal->removeChunk($pages);
                $this->purges->urls($urls);
            }

            $count += $pages->count();
        });

        if ($count > 0 && $mode !== RefreshMode::Clear) {
            GeneratePages::start();
        }

        return $count;
    }

    /**
     * One that was waiting keeps its place and its date, which says whether the queue works.
     *
     * @param  Builder<Page>  $query
     */
    private function enqueue(Builder $query): void
    {
        $query->whereNull('dateQueued')->update(['dateQueued' => now('UTC')]);
    }

    /** @return Builder<Page> */
    private function pages(?int $siteId): Builder
    {
        return Page::query()->when($siteId !== null, fn (Builder $query) => $query->where('siteId', $siteId));
    }
}
