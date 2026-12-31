<?php

namespace MauricioDulce\PeakCache;

use CraftCms\Cms\Database\Table;
use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use MauricioDulce\PeakCache\Data\PageUrl;
use MauricioDulce\PeakCache\Models\Page;
use MauricioDulce\PeakCache\Support\Patterns;

/** Finds the pages that nobody has visited yet. */
readonly class SitePages
{
    private const string HOME = '__home__';

    public function __construct(private Settings $settings, private PageUrls $urls) {}

    public function discover(?int $siteId = null): void
    {
        foreach ($this->urls->sites() as $site) {
            if ($siteId === null || $site->id === $siteId) {
                $this->discoverSite($site);
            }
        }
    }

    private function discoverSite(Site $site): void
    {
        $this->add($site, collect($this->settings->extraUris)
            ->filter(fn (array $row): bool => in_array($row['site'] ?? '', ['', $site->uid], true))
            ->pluck('uri'));

        $types = array_values(array_filter(Elements::getAllElementTypes(), fn (string $type): bool => is_a($type, ElementInterface::class, true) && $type::hasUris()));

        DB::table(Table::ELEMENTS_SITES, 'sites')
            ->join(Table::ELEMENTS.' as elements', 'elements.id', '=', 'sites.elementId')
            ->where('sites.siteId', $site->id)
            ->where('sites.enabled', true)
            ->where('elements.enabled', true)
            ->where('elements.archived', false)
            ->whereIn('elements.type', $types)
            ->whereNotNull('sites.uri')
            ->whereNull(['elements.dateDeleted', 'elements.draftId', 'elements.revisionId'])
            ->select(['sites.id', 'sites.uri'])
            ->chunkById(500, fn (Collection $rows) => $this->add($site, $rows->pluck('uri')), 'sites.id', 'id');
    }

    /** @param Collection<int, mixed> $uris */
    private function add(Site $site, Collection $uris): void
    {
        $room = $this->settings->maxPages - Page::query()->where('siteId', $site->id)->where(fn (Builder $query) => $query->whereNotNull('dateCached')->orWhereNotNull('dateQueued'))->count();

        $rows = $uris
            ->map(fn (mixed $uri): ?PageUrl => $this->urls->fromUri($site, $uri === self::HOME ? '' : (string) $uri))
            ->filter(fn (?PageUrl $page): bool => $page !== null && $page->site->id === $site->id && Patterns::allow($page, $this->settings))
            ->map(fn (PageUrl $page): array => PageStore::attributes($page));

        if ($room > 0 && $rows->isNotEmpty()) {
            Page::query()->insertOrIgnore($rows->take($room)->values()->all());
        }
    }
}
