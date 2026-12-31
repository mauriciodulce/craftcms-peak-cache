<?php

namespace MauricioDulce\PeakCache;

use CraftCms\Cms\Cache\CacheDependencies;
use DateTimeInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use MauricioDulce\PeakCache\Data\PageUrl;
use MauricioDulce\PeakCache\Enums\SkipReason;
use MauricioDulce\PeakCache\Events\PageSaved;
use MauricioDulce\PeakCache\Events\PageSaving;
use MauricioDulce\PeakCache\Models\Page;
use MauricioDulce\PeakCache\Purgers\ProxyPurges;
use MauricioDulce\PeakCache\Storage\PageFiles;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

readonly class PageStore
{
    public function __construct(
        private Settings $settings,
        private Changes $changes,
        private PageFiles $files,
        private PageRemoval $removal,
        private ProxyPurges $purges,
    ) {}

    /** The page as it is now, unless it expired. */
    public function find(PageUrl $url): ?Page
    {
        return Page::query()->cached()
            ->where('hash', $url->hash())
            ->where(fn ($query) => $query->whereNull('dateExpires')->orWhere('dateExpires', '>', now('UTC')))
            ->first();
    }

    /** @param int $since The last change before the page started to render. */
    public function save(PageUrl $url, Response $response, CacheDependencies $dependencies, int $since): ?SkipReason
    {
        event($event = new PageSaving($url, $response, (string) $response->getContent(), $dependencies->getTags()));

        if (! $event->save) {
            return SkipReason::Vetoed;
        }

        $lock = Cache::lock('peak-cache:save:'.$url->hash(), 30);

        if (! $lock->get()) {
            return SkipReason::Locked;
        }

        try {
            return $this->write($url, $event->html, Changes::normalizeAll($event->tags), $this->expiry($dependencies->getExpiryDate()), $since);
        } catch (Throwable $exception) {
            // A visitor gets the page in any case.
            report($exception);
            rescue(fn () => $this->forget($url));

            return SkipReason::Failed;
        } finally {
            $lock->release();
        }
    }

    /** @param list<string> $tags */
    private function write(PageUrl $url, string $html, array $tags, ?DateTimeInterface $expiry, int $since): ?SkipReason
    {
        $watched = [...$tags, Changes::EVERYTHING, Changes::site((int) $url->site->id), Changes::page($url->hash())];

        if (! $this->hasRoom($url)) {
            return SkipReason::Limit;
        }

        if ($this->changes->happenedSince($since, $watched)) {
            $this->forget($url);

            return SkipReason::Changed;
        }

        if ($this->settings->timestamp) {
            $html .= "\n<!-- Saved ".now()->toIso8601ZuluString().' -->';
        }

        $wasExpired = $this->isExpired($url);

        // The tags go first: from here on, a change finds the page even before its file is there.
        $page = $this->record($url, $tags, ['dateCached' => now(), 'dateExpires' => $expiry, 'size' => strlen($html), 'skipped' => null]);
        $this->files->write($url->folder(), $html);

        if ($wasExpired) {
            $this->purges->urls([$url->url()]);
        }

        if ($this->changes->happenedSince($since, $watched)) {
            $this->forget($url);

            return SkipReason::Changed;
        }

        event(new PageSaved($page));

        return null;
    }

    /** The page cannot be saved now, so an old copy cannot stay either. */
    public function forget(PageUrl $url, bool $isGone = false): void
    {
        $query = Page::query()->where('hash', $url->hash());
        $wasExpired = $this->isExpired($url);

        if ($query->clone()->cached()->exists()) {
            $this->removal->remove($query->clone());
        }

        // After the file is gone, so the proxy cannot take the old one again.
        if ($wasExpired) {
            $this->purges->urls([$url->url()]);
        }

        if ($isGone) {
            $query->whereNull('dateCached')->delete();
        }
    }

    /** A visit can replace it before the scheduler sees it, and then nothing else would tell the proxy. */
    private function isExpired(PageUrl $url): bool
    {
        return Page::query()->cached()->where('hash', $url->hash())->where('dateExpires', '<=', now('UTC'))->exists();
    }

    /** Pages without a file do not count. */
    private function hasRoom(PageUrl $url): bool
    {
        $saved = Page::query()->cached()->where('siteId', $url->site->id);

        return $saved->clone()->where('hash', $url->hash())->exists() || $saved->count() < $this->settings->maxPages;
    }

    /**
     * @param  list<string>  $tags
     * @param  array<string, mixed>  $attributes
     */
    private function record(PageUrl $url, array $tags, array $attributes): Page
    {
        return DB::transaction(function () use ($url, $tags, $attributes): Page {
            $page = Page::query()->updateOrCreate(['hash' => $url->hash()], [...self::attributes($url), ...$attributes]);
            DB::table(Page::TAGS_TABLE)->where('pageId', $page->id)->delete();

            foreach (array_chunk($tags, 500) as $chunk) {
                DB::table(Page::TAGS_TABLE)->insertOrIgnore(array_map(fn (string $tag): array => ['pageId' => $page->id, 'tag' => $tag], $chunk));
            }

            return $page;
        });
    }

    /** @return array<string, mixed> */
    public static function attributes(PageUrl $url): array
    {
        return [
            'siteId' => $url->site->id,
            'hash' => $url->hash(),
            'url' => $url->url(),
            'uri' => $url->uri(),
            'query' => $url->query,
            'folder' => $url->folder(),
        ];
    }

    private function expiry(?DateTimeInterface $content): ?DateTimeInterface
    {
        $lifetime = $this->settings->lifetime > 0 ? now()->addHours($this->settings->lifetime) : null;

        return $content === null || $lifetime === null ? $content ?? $lifetime : min($content, $lifetime);
    }
}
