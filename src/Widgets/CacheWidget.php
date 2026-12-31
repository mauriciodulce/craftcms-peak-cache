<?php

namespace MauricioDulce\PeakCache\Widgets;

use CraftCms\Cms\Dashboard\Widgets\Widget;
use CraftCms\Cms\Ui\Nodes\Table;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use CraftCms\Cms\Ui\UiHtmlRenderer;
use CraftCms\Cms\Ui\UiResolver;
use CraftCms\Cms\Utility\Utilities;
use Illuminate\Support\Facades\Gate;
use MauricioDulce\PeakCache\CacheStatus;
use MauricioDulce\PeakCache\Cp\CacheScreen;
use MauricioDulce\PeakCache\Permissions;
use MauricioDulce\PeakCache\Utilities\CacheUtility;
use Override;

class CacheWidget extends Widget
{
    #[Override]
    public static function displayName(): string
    {
        return 'Page Cache';
    }

    #[Override]
    public static function icon(): string
    {
        return 'gauge-high';
    }

    #[Override]
    public static function isSelectable(): bool
    {
        return parent::isSelectable() && (app(Utilities::class)->checkAuthorization(CacheUtility::class) || Gate::check(Permissions::REFRESH));
    }

    #[Override]
    protected static function allowMultipleInstances(): bool
    {
        return false;
    }

    public function component(): string
    {
        return 'craft:html-widget';
    }

    /** @return array<string, mixed> */
    #[Override]
    public function props(): array
    {
        $status = app(CacheStatus::class);
        $canRefresh = Gate::check(Permissions::REFRESH) && $status->isEnabled();

        $ui = Ui::make([
            // A dashboard column has no room for the actions of each site.
            Table::make('peak-cache-widget-sites')
                ->columns([
                    ['key' => 'name', 'label' => 'Site', 'rowHeader' => true],
                    ['key' => 'saved', 'label' => 'Saved'],
                    ['key' => 'queued', 'label' => 'In the queue'],
                    ['key' => 'skipped', 'label' => 'Not saved'],
                ])
                ->rows($status->sites()),
            ...$canRefresh ? [CacheScreen::button('widget-refresh', 'refresh', 'Refresh every page')] : [],
        ]);

        return ['html' => app(UiHtmlRenderer::class)->render(app(UiResolver::class)->resolve($ui, new UiContext))];
    }
}
