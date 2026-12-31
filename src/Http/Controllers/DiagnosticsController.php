<?php

namespace MauricioDulce\PeakCache\Http\Controllers;

use CraftCms\Cms\Http\Requests\TableRequest;
use CraftCms\Cms\Http\Responses\CpScreenResponse;
use CraftCms\Cms\Support\Facades\I18N;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Ui\Controls\Textarea;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Nodes\Heading;
use CraftCms\Cms\Ui\Nodes\MarkdownContent;
use CraftCms\Cms\Ui\Nodes\Table;
use CraftCms\Cms\Ui\Ui;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use MauricioDulce\PeakCache\Cp\CacheScreen;
use MauricioDulce\PeakCache\Cp\PagesTable;
use MauricioDulce\PeakCache\Cp\TagLabels;
use MauricioDulce\PeakCache\Models\Page;
use MauricioDulce\PeakCache\Permissions;
use MauricioDulce\PeakCache\ServerRules\ServerRules;

class DiagnosticsController
{
    private const int TAGS = 500;

    public function overview(CacheScreen $screen): CpScreenResponse
    {
        return new CpScreenResponse()->title('Cache')->ui($screen->ui());
    }

    public function pages(Request $request): CpScreenResponse
    {
        $tag = $request->query('tag');
        $param = $request->query('param');

        return $this->screen(match (true) {
            is_string($tag) => "Pages with the tag “{$tag}”",
            is_string($param) => "Pages with the parameter “{$param}”",
            default => 'Pages',
        })->ui(Ui::make([PagesTable::make($request)]));
    }

    public function data(TableRequest $request): JsonResponse
    {
        return PagesTable::data($request);
    }

    public function page(int $id): CpScreenResponse
    {
        $page = Page::query()->findOrFail($id);
        $labels = TagLabels::for($page->tags());
        $formatter = I18N::getFormatter();
        $site = Sites::getSiteById($page->siteId, true)?->getName() ?? '';

        $details = array_filter([
            'Address' => $page->url,
            'Site' => $site,
            'Status' => $page->status(),
            'Why it was not saved' => $page->skipped?->label(),
            'Saved' => $page->dateCached === null ? null : $formatter->asDateTime($page->dateCached),
            'Expires' => $page->dateExpires === null ? null : $formatter->asDateTime($page->dateExpires),
        ], filled(...));

        return $this->screen('/'.$page->uri)
            ->addCrumb('Pages', route('craftcms-peak-cache.pages'))
            ->ui(Ui::make([
                Table::make('peak-cache-page')
                    ->columns([['key' => 'name', 'label' => 'Detail', 'rowHeader' => true], ['key' => 'value', 'label' => 'Value', 'wrap' => true]])
                    ->rows(array_map(fn (string $name, string $value): array => ['name' => $name, 'value' => $value], array_keys($details), $details)),
                ...Gate::check(Permissions::REFRESH) ? [CacheScreen::button('refresh-page', 'refresh-page', 'Refresh this page', params: ['id' => $page->id])] : [],
                Heading::make('peak-cache-page-tags', 'What refreshes this page'),
                $this->tagsTable(array_map(fn (string $tag, string $label): array => ['tag' => $tag, 'label' => $label], array_keys($labels), $labels))
                    ->emptyMessage('Nothing. Only a refresh of its address, of its site or of everything.'),
            ]));
    }

    public function tags(): CpScreenResponse
    {
        $counts = DB::table(Page::TAGS_TABLE)->select('tag')->selectRaw('count(*) as pages')->groupBy('tag')
            ->orderByDesc('pages')->orderBy('tag')->limit(self::TAGS)->pluck('pages', 'tag');
        $labels = TagLabels::for(array_values(array_map(strval(...), $counts->keys()->all())));

        return $this->screen('Tags')->ui(Ui::make([
            Heading::make('peak-cache-tags-heading', 'What refreshes the pages')->description('The '.self::TAGS.' tags with the most pages.'),
            $this->tagsTable(array_map(fn (string $tag, string $label): array => ['tag' => $tag, 'label' => $label, 'pages' => (int) $counts[$tag]], array_keys($labels), $labels), counts: true)
                ->emptyMessage('No pages yet.'),
        ]));
    }

    public function params(): CpScreenResponse
    {
        $counts = [];

        foreach (Page::query()->toBase()->where('query', '!=', '')->select('query')->cursor() as $row) {
            foreach (explode('&', (string) $row->query) as $pair) {
                $name = explode('=', $pair, 2)[0];
                $counts[$name] = ($counts[$name] ?? 0) + 1;
            }
        }

        arsort($counts);

        return $this->screen('Parameters')->ui(Ui::make([
            Table::make('peak-cache-params')
                ->columns([['key' => 'name', 'label' => 'Parameter', 'rowHeader' => true], ['key' => 'pages', 'label' => 'Pages', 'sortable' => true]])
                ->rows(array_map(fn (string $name, int $pages): array => [
                    'name' => ['label' => $name, 'url' => route('craftcms-peak-cache.pages', ['param' => $name])],
                    'pages' => $pages,
                ], array_map(strval(...), array_keys($counts)), $counts))
                ->emptyMessage('No page was saved with its own parameters.'),
        ]));
    }

    public function rules(ServerRules $rules): CpScreenResponse
    {
        $names = ['nginx' => 'nginx', 'apache' => 'Apache and LiteSpeed', 'caddy' => 'Caddy and FrankenPHP'];
        $nodes = [MarkdownContent::make('peak-cache-rules-intro', 'With these rules the web server answers a saved page without starting PHP. They have the values of this site, so copy them again after a change in the sites or in the settings.')];

        foreach ($rules->all() as $server => $text) {
            $nodes[] = Field::make($names[$server], Textarea::make($server)->value($text)->rows(16)->monospace()->mode('readOnly'));
        }

        return $this->screen('Server rules')->ui(Ui::make($nodes));
    }

    private function screen(string $title): CpScreenResponse
    {
        return new CpScreenResponse()->title($title)->addCrumb('Cache', 'craftcms-peak-cache');
    }

    /** @param list<array{tag: string, label: string, pages?: int}> $rows */
    private function tagsTable(array $rows, bool $counts = false): Table
    {
        return Table::make('peak-cache-tags')
            ->columns([
                ['key' => 'label', 'label' => 'What has to change', 'wrap' => true, 'rowHeader' => true],
                ['key' => 'tag', 'label' => 'Tag', 'wrap' => true],
                ...$counts ? [['key' => 'pages', 'label' => 'Pages', 'sortable' => true]] : [],
            ])
            ->rows(array_map(fn (array $row): array => [
                ...$row,
                'tag' => ['label' => $row['tag'], 'url' => route('craftcms-peak-cache.pages', ['tag' => $row['tag']])],
                '_search' => "{$row['label']} {$row['tag']}",
            ], $rows))
            ->searchable();
    }
}
