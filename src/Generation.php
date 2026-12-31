<?php

namespace MauricioDulce\PeakCache;

use Closure;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use MauricioDulce\PeakCache\Data\GeneratedPage;
use MauricioDulce\PeakCache\Enums\SkipReason;
use MauricioDulce\PeakCache\Models\Page;
use MauricioDulce\PeakCache\Purgers\ProxyPurges;

/** Works through the pages in the queue, which are rows of the table: a page that changes twice waits once. */
readonly class Generation
{
    private const string ALIVE = 'peak-cache:alive';

    /** Before another try with a page that somebody else is saving, or that is changing. */
    private const int PAUSE = 250;

    private const int TRIES = 3;

    public function __construct(
        private Settings $settings,
        private PageRemoval $removal,
        private ProxyPurges $purges,
        private Drivers $drivers,
    ) {}

    /** Only one process generates at a time, so the limit of pages at once is for the whole site. */
    public function lock(): Lock
    {
        return Cache::lock('peak-cache:generate', 120);
    }

    /** Whether some process has generated pages lately. */
    public static function isAlive(): bool
    {
        return Cache::has(self::ALIVE);
    }

    /**
     * @param  Closure(int, int): void  $progress  Gets how many are done and how many are left.
     * @return bool False when another process is doing it.
     */
    public function run(int $seconds, Closure $progress): bool
    {
        $lock = $this->lock();

        if (! $lock->get()) {
            return false;
        }

        $done = 0;
        $deadline = microtime(true) + $seconds;

        try {
            $this->recover();

            while (microtime(true) < $deadline && ($pages = $this->claim()) !== []) {
                $this->generate($pages);
                $done += count($pages);
                Cache::put(self::ALIVE, true, now()->addMinutes(Refresher::LATE));
                $progress($done, Page::query()->queued()->count());
            }
        } finally {
            $this->recover();
            $lock->release();
        }

        return true;
    }

    /** @return array<string, Page> By URL. */
    private function claim(): array
    {
        $pages = Page::query()->queued()->orderBy('dateQueued')->orderBy('id')->limit($this->settings->concurrency)->get();

        // Before the pages render: a change after this puts them in the queue again.
        foreach ($pages as $page) {
            Page::query()->whereKey($page->id)->update(['dateQueued' => null, 'dateClaimed' => $page->getRawOriginal('dateQueued')]);
        }

        return $pages->keyBy('url')->all();
    }

    /** Only one process generates, so what is claimed when it starts or stops was left halfway. */
    private function recover(): void
    {
        foreach (Page::query()->whereNotNull('dateClaimed')->get() as $page) {
            Page::query()->whereKey($page->id)->update(['dateQueued' => $page->getRawOriginal('dateClaimed'), 'dateClaimed' => null]);
        }
    }

    /** @param array<string, Page> $pages */
    private function generate(array $pages): void
    {
        $results = $this->drivers->generator()->generate(array_keys($pages), $this->settings->generateTimeout);
        $saved = [];

        foreach ($pages as $url => $page) {
            $result = $results[$url] ?? new GeneratedPage(null);

            if ($result->isSaved()) {
                $saved[] = $url;
            } else {
                $this->discard($page, $result);
            }

            $this->limitTries($page);
            Page::query()->whereKey($page->id)->update(['dateClaimed' => null]);
        }

        $this->purges->urls($saved);
    }

    /** An old page is never kept because the new one failed. */
    private function discard(Page $page, GeneratedPage $result): void
    {
        $reason = $result->reason();
        $this->remove($page);

        if (in_array($reason, [SkipReason::Changed, SkipReason::Locked], true)) {
            Sleep::for(self::PAUSE)->milliseconds();
            Page::query()->whereKey($page->id)->whereNull('dateQueued')->update(['dateQueued' => now('UTC')]);
        } elseif ($result->isGone()) {
            Page::query()->whereKey($page->id)->whereNull('dateCached')->delete();
        } else {
            Page::query()->whereKey($page->id)->update(['skipped' => $reason]);
        }
    }

    /** One that is in the queue again changed while it was generated. If it does so itself, it would never end. */
    private function limitTries(Page $page): void
    {
        $key = "peak-cache:tries:{$page->hash}";

        if (! Page::query()->whereKey($page->id)->queued()->exists()) {
            Cache::forget($key);

            return;
        }

        Cache::add($key, 0, now()->addHour());

        if (Cache::increment($key) >= self::TRIES) {
            Page::query()->whereKey($page->id)->update(['dateQueued' => null]);
            $this->remove($page);
            Page::query()->whereKey($page->id)->update(['skipped' => SkipReason::Unstable]);
            Cache::forget($key);
        }
    }

    private function remove(Page $page): void
    {
        $this->removal->remove(Page::query()->whereKey($page->id));
        $this->purges->urls([$page->url]);
    }
}
