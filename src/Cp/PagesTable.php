<?php

namespace MauricioDulce\PeakCache\Cp;

use CraftCms\Cms\Http\Requests\TableRequest;
use CraftCms\Cms\Support\Facades\I18N;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Ui\Nodes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use MauricioDulce\PeakCache\Models\Page;
use MauricioDulce\PeakCache\Permissions;

final class PagesTable
{
    private const array FILTERS = ['tag', 'param', 'skipped'];

    public static function make(Request $request): Table
    {
        return Table::make('peak-cache-pages')
            ->columns([
                ['key' => 'url', 'label' => 'Page', 'sortable' => true, 'wrap' => true, 'rowHeader' => true],
                ['key' => 'site', 'label' => 'Site'],
                ['key' => 'status', 'label' => 'Status', 'wrap' => true],
                ['key' => 'dateCached', 'label' => 'Saved', 'sortable' => true],
                ['key' => 'dateExpires', 'label' => 'Expires', 'sortable' => true],
                ['key' => 'size', 'label' => 'Size', 'sortable' => true],
                ['key' => 'actions', 'label' => 'Actions', 'headerSrOnly' => true],
            ])
            ->dataUrl(route('craftcms-peak-cache.pages.data', array_filter($request->only(self::FILTERS), is_string(...))))
            ->searchable('Search by address')
            ->emptyMessage('No pages yet.');
    }

    public static function data(TableRequest $request): JsonResponse
    {
        $search = $request->search();
        $tag = $request->query('tag');
        $param = $request->query('param');
        $sort = $request->sort()[0];
        $column = in_array($sort['field'], ['url', 'dateCached', 'dateExpires', 'size'], true) ? $sort['field'] : 'url';

        $pages = Page::query()
            ->when(filled($search), fn (Builder $query) => $query->whereLike('url', '%'.addcslashes((string) $search, '%_\\').'%'))
            ->when(is_string($tag), fn (Builder $query) => $query->whereIn('id', DB::table(Page::TAGS_TABLE)->select('pageId')->where('tag', $tag)))
            ->when(is_string($param), fn (Builder $query) => $query->where(fn (Builder $query) => self::whereParam($query, (string) $param)))
            ->when($request->query('skipped') !== null, fn (Builder $query) => $query->whereNotNull('skipped'))
            ->orderBy($column, $sort['direction'] === 'desc' ? 'desc' : 'asc')
            ->orderBy('id')
            ->paginate(max(1, min($request->limit(), 250)), page: $request->page());

        return new JsonResponse([
            'data' => Table::prepareRows(array_values($pages->getCollection()->map(self::row(...))->all())),
            'pagination' => [
                'total' => $pages->total(),
                'per_page' => $pages->perPage(),
                'current_page' => $pages->currentPage(),
                'last_page' => $pages->lastPage(),
                'next_page_url' => $pages->nextPageUrl(),
                'prev_page_url' => $pages->previousPageUrl(),
                'from' => $pages->firstItem(),
                'to' => $pages->lastItem(),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private static function row(Page $page): array
    {
        $formatter = I18N::getFormatter();

        return [
            'id' => $page->id,
            'url' => ['label' => $page->url, 'url' => route('craftcms-peak-cache.pages.show', $page->id)],
            'site' => Sites::getSiteById($page->siteId, true)?->getName() ?? '',
            'status' => $page->skipped === null ? $page->status() : "{$page->status()}: {$page->skipped->label()}",
            'dateCached' => $page->dateCached === null ? '' : $formatter->asDateTime($page->dateCached),
            'dateExpires' => $page->dateExpires === null ? '' : $formatter->asDateTime($page->dateExpires),
            'size' => $page->size === 0 ? '' : (string) Number::fileSize($page->size, 1),
            'actions' => ['actions' => request()->user()?->can(Permissions::REFRESH) ? [
                ['label' => 'Refresh', 'url' => CacheScreen::actionUrl('refresh-page'), 'params' => ['id' => $page->id], 'context' => $page->url],
            ] : []],
        ];
    }

    /** @param Builder<Page> $query */
    private static function whereParam(Builder $query, string $param): void
    {
        $param = addcslashes($param, '%_\\');

        foreach (["{$param}=%", "%&{$param}=%"] as $pattern) {
            $query->orWhereLike('query', $pattern, caseSensitive: true);
        }
    }
}
