<?php

namespace MauricioDulce\PeakCache;

use CraftCms\Cms\Cache\Events\CacheTagsInvalidated;
use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Element\ElementHelper;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Craft can announce a change before its transaction ends, so the pages wait for the end of the request or job. */
class PendingChanges
{
    private const int MAX = 1000;

    /** @var array<string, true> */
    private array $tags = [];

    private bool $everything = false;

    public function __construct(private readonly Refresher $refresher) {}

    public function add(CacheTagsInvalidated $event): void
    {
        if ($event->element !== null && $this->isInvisible($event->element)) {
            return;
        }

        $this->tags += array_fill_keys($event->tags, true);

        if (count($this->tags) >= self::MAX) {
            $this->flush();
        }
    }

    public function addEverything(): void
    {
        $this->everything = true;
    }

    public function flush(): void
    {
        if ($this->tags !== [] || $this->everything) {
            DB::afterCommit($this->refresh(...));
        }
    }

    private function refresh(): void
    {
        $tags = array_map(strval(...), array_keys($this->tags));
        $everything = $this->everything;
        $this->tags = [];
        $this->everything = false;

        try {
            if ($everything) {
                $this->refresher->rebuild();
            } elseif ($tags !== []) {
                $this->refresher->refreshTags($tags);
            }
        } catch (Throwable $exception) {
            // The content is saved already: an error here must not look like a failed save.
            report($exception);
        }
    }

    private function isInvisible(ElementInterface $element): bool
    {
        try {
            return ElementHelper::isDraftOrRevision($element);
        } catch (Throwable) {
            return false;
        }
    }
}
