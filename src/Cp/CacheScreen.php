<?php

namespace MauricioDulce\PeakCache\Cp;

use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Ui\Contracts\Node;
use CraftCms\Cms\Ui\Controls\Textarea;
use CraftCms\Cms\Ui\Enums\Direction;
use CraftCms\Cms\Ui\Enums\Spacing;
use CraftCms\Cms\Ui\Nodes\Button;
use CraftCms\Cms\Ui\Nodes\Callout;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Nodes\Form;
use CraftCms\Cms\Ui\Nodes\Group;
use CraftCms\Cms\Ui\Nodes\Heading;
use CraftCms\Cms\Ui\Nodes\Table;
use CraftCms\Cms\Ui\Ui;
use Illuminate\Support\Facades\Gate;
use MauricioDulce\PeakCache\CacheStatus;
use MauricioDulce\PeakCache\Drivers;
use MauricioDulce\PeakCache\Permissions;
use MauricioDulce\PeakCache\Refresher;

/** The state of the cache and what can be done with it, for the utility and the section. */
readonly class CacheScreen
{
    public function __construct(
        private CacheStatus $status,
        private Refresher $refresher,
        private Drivers $drivers,
    ) {}

    public static function actionUrl(string $action): string
    {
        return Url::cpUrl("actions/craftcms-peak-cache/{$action}");
    }

    public function ui(): Ui
    {
        return Ui::make([
            ...$this->recommendations(),
            $this->sites(),
            ...$this->status->isEnabled() ? $this->refresh() : [],
            ...$this->remove(),
        ]);
    }

    /** @return list<Node> */
    public function recommendations(): array
    {
        return array_map(
            fn (array $item): Node => Callout::make("peak-cache-{$item['id']}", $item['text'])->variant($item['important'] ? 'warning' : 'info'),
            $this->status->recommendations(),
        );
    }

    public function sites(): Table
    {
        $refresh = Gate::check(Permissions::REFRESH) && $this->status->isEnabled();
        $clear = Gate::check(Permissions::CLEAR);

        return Table::make('peak-cache-sites')
            ->columns([
                ['key' => 'name', 'label' => 'Site', 'rowHeader' => true],
                ['key' => 'saved', 'label' => 'Saved'],
                ['key' => 'queued', 'label' => 'In the queue'],
                ['key' => 'skipped', 'label' => 'Not saved'],
                ['key' => 'size', 'label' => 'Size'],
                ...$refresh || $clear ? [['key' => 'actions', 'label' => 'Actions', 'headerSrOnly' => true]] : [],
            ])
            ->rows(array_map(fn (array $site): array => [
                ...$site,
                'actions' => ['actions' => [
                    ...$refresh ? [['label' => 'Refresh', 'url' => self::actionUrl('refresh'), 'params' => ['site' => $site['id']], 'context' => $site['name']]] : [],
                    ...$clear ? [['label' => 'Remove pages', 'url' => self::actionUrl('clear'), 'params' => ['site' => $site['id']], 'context' => $site['name'], 'confirm' => "Remove every saved page of “{$site['name']}”?"]] : [],
                ]],
            ], $this->status->sites()));
    }

    /** @return list<Node> */
    private function refresh(): array
    {
        return [
            ...Gate::check(Permissions::REFRESH) ? [
                Heading::make('peak-cache-refresh', 'Refresh')->description("{$this->refresher->mode()->label()}."),
                Group::make('peak-cache-refresh-buttons', [
                    self::button('refresh', 'refresh', 'Refresh every page'),
                    self::button('refresh-expired', 'refresh-expired', 'Refresh expired pages'),
                ])->direction(Direction::Horizontal),
                self::list('refresh-urls', 'urls', 'Pages', 'A full address in each line. `*` stands for anything: `https://example.com/news/*`.', 'Refresh these pages'),
                self::list('refresh-tags', 'tags', 'Tags', 'A cache tag in each line. The page of each tag lists the pages that have it.', 'Refresh pages with these tags'),
            ] : [],
            ...Gate::check(Permissions::GENERATE) ? [
                Heading::make('peak-cache-generate', 'Generate')->description('Finds the pages of every site, also those that nobody has visited, and saves them again in the queue.'),
                self::button('generate', 'generate', 'Generate every page'),
            ] : [],
        ];
    }

    /** @return list<Node> */
    private function remove(): array
    {
        $clear = Gate::check(Permissions::CLEAR);
        $purge = Gate::check(Permissions::PURGE) && $this->drivers->purger() !== null;

        if (! $clear && ! $purge) {
            return [];
        }

        return [
            Heading::make('peak-cache-remove', 'Remove'),
            ...$clear ? [
                Group::make('peak-cache-remove-buttons', [
                    self::button('clear', 'clear', 'Remove every page', 'Remove every saved page? The site makes them again as people visit them.'),
                    self::button('flush', 'flush', 'Forget every page', 'Remove every saved page, and forget which pages there were?'),
                ])->direction(Direction::Horizontal),
            ] : [],
            ...$purge ? [
                Group::make('peak-cache-purge-buttons', [
                    self::button('purge', 'purge', 'Empty the proxy', 'Remove every page from the proxy?'),
                    self::button('test-purger', 'test-purger', 'Test the proxy'),
                ])->direction(Direction::Horizontal),
            ] : [],
        ];
    }

    /** @param array<string, mixed> $params */
    public static function button(string $id, string $action, string $label, ?string $confirm = null, array $params = []): Form
    {
        return Form::make("peak-cache-{$id}-form", [
            Group::make("peak-cache-{$id}-group", [Button::make("peak-cache-{$id}-button", $label)->submit()])->direction(Direction::Horizontal),
        ])
            ->action(self::actionUrl($action))
            ->params($params)
            ->confirm($confirm);
    }

    private static function list(string $action, string $name, string $label, string $instructions, string $button): Form
    {
        return Form::make("peak-cache-{$action}-form", [
            Field::make($label, Textarea::make($name)->rows(3)->monospace())->instructions($instructions),
            Group::make("peak-cache-{$action}-buttons", [Button::make("peak-cache-{$action}-button", $button)->submit()])->direction(Direction::Horizontal),
        ])->action(self::actionUrl($action))->gap(Spacing::Medium);
    }
}
