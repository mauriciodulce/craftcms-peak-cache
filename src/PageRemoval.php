<?php

namespace MauricioDulce\PeakCache;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use MauricioDulce\PeakCache\Models\Page;
use MauricioDulce\PeakCache\Storage\PageFiles;
use Throwable;

/**
 * Removes pages in three steps: their rows get a date in the past, then the files go, and then the rows forget them.
 * If it stops halfway, or a file cannot be deleted, the date is still there and the scheduler tries again.
 */
readonly class PageRemoval
{
    private const string REMOVED = '2000-01-01 00:00:00';

    private const int CHUNK = 200;

    public function __construct(private PageFiles $files) {}

    /** @param Builder<Page> $query */
    public function remove(Builder $query): void
    {
        $query->chunkById(self::CHUNK, fn (Collection $pages) => $this->removeChunk($pages));
    }

    /** @param Collection<int, Page> $pages */
    public function removeChunk(Collection $pages): void
    {
        $this->mark(Page::query()->whereKey($pages->modelKeys()));
        $removed = [];
        $error = null;

        foreach ($pages as $page) {
            try {
                $this->files->delete($page->folder);
                $removed[] = $page->id;
            } catch (Throwable $exception) {
                $error = $exception;
            }
        }

        $this->forget(Page::query()->whereKey($removed));

        if ($error !== null) {
            report($error);
        }
    }

    public function removeEverything(): void
    {
        $this->mark(Page::query());

        if ($this->files->clear()) {
            $this->forget(Page::query());
        } else {
            $this->remove(Page::query()->cached());
        }
    }

    public function retry(): void
    {
        $this->remove(Page::query()->cached()->where('dateExpires', self::REMOVED));
    }

    /** @param Builder<Page> $query */
    private function mark(Builder $query): void
    {
        $query->cached()->update(['dateExpires' => self::REMOVED]);
    }

    /**
     * A page that was saved again in the meantime has another date, and stays.
     *
     * @param  Builder<Page>  $query
     */
    private function forget(Builder $query): void
    {
        $query->where('dateExpires', self::REMOVED)->update(['dateCached' => null, 'dateExpires' => null, 'size' => 0]);
    }
}
