<?php

namespace MauricioDulce\PeakCache\Cp;

use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Ui\Controls\Choice;
use CraftCms\Cms\Ui\Controls\Control;
use CraftCms\Cms\Ui\Controls\Lightswitch;
use CraftCms\Cms\Ui\Controls\Number;
use CraftCms\Cms\Ui\Controls\Table;
use CraftCms\Cms\Ui\Controls\Text;
use CraftCms\Cms\Ui\Controls\Textarea;
use CraftCms\Cms\Ui\Nodes\Callout;
use CraftCms\Cms\Ui\Nodes\Field;
use CraftCms\Cms\Ui\Ui;
use MauricioDulce\PeakCache\Drivers;
use MauricioDulce\PeakCache\Enums\QueryMode;
use MauricioDulce\PeakCache\Enums\RefreshMode;
use MauricioDulce\PeakCache\Jobs\GeneratePages;
use MauricioDulce\PeakCache\Storage\PageFiles;

readonly class SettingsScreen
{
    private const array GENERATORS = ['http' => 'Visits to the address of each page', 'process' => 'A PHP process for each page, for a site that cannot reach its own address'];

    public function __construct(private Drivers $drivers) {}

    public function ui(): Ui
    {
        return Ui::make()
            ->addTab('General', $this->general())
            ->addTab('Parameters', $this->parameters())
            ->addTab('Files', $this->files())
            ->addTab('Generation', $this->generation())
            ->addTab('Proxy', $this->proxy())
            ->addTab('Advanced', $this->advanced());
    }

    /** @return list<Field|Callout> */
    private function general(): array
    {
        return [
            Field::make('Cache pages', Lightswitch::make('enabled'))
                ->instructions('Saving these settings removes every saved page.'),
            Field::make('When content changes', self::choice('refreshMode', array_map(
                fn (RefreshMode $mode): array => ['value' => $mode->value, 'label' => $mode->label()],
                RefreshMode::cases(),
            ))),
            ...GeneratePages::hasWorker() ? [] : [Callout::make('peak-cache-worker', 'The queue of this site has no worker, so for now pages are always removed and saved again on their next visit.')],
            Field::make('Included pages', $this->rows('included', 'pattern', 'Page', 'news/*'))
                ->instructions('Without the domain. `*` stands for anything, and an empty page is the home page. With no rows, every page is included.'),
            Field::make('Excluded pages', $this->rows('excluded', 'pattern', 'Page', 'account/*'))
                ->instructions('They win over the included ones.'),
        ];
    }

    /** @return list<Field> */
    private function parameters(): array
    {
        return [
            Field::make('An address with parameters', self::choice('queryMode', array_map(
                fn (QueryMode $mode): array => ['value' => $mode->value, 'label' => $mode->label()],
                QueryMode::cases(),
            )))->instructions('Previews, tokens and the page numbers of Craft are never ignored.'),
            Field::make('Parameters that do not change the page', Textarea::make('ignoredParams')->rows(8)->monospace())
                ->instructions('One in each line, such as `utm_*`. An address that only has these gets the page without parameters.'),
            Field::make('Parameters with their own page', Textarea::make('separateParams')->rows(4)->monospace())
                ->instructions('One in each line. Only for the option that saves separate pages.'),
        ];
    }

    /** @return list<Field> */
    private function files(): array
    {
        return [
            Field::make('Folder', Text::make('folder')->monospace())->required()
                ->instructions('Inside the web root. Copy the server rules again if you change it.'),
            Field::make('Save a gzip copy', Lightswitch::make('gzip')),
            Field::make('Save a Brotli copy', Lightswitch::make('brotli'))
                ->instructions(PageFiles::hasBrotli() ? 'The web server also has to support it.' : 'PHP does not have the `brotli` extension, so this does nothing yet.'),
            Field::make('Hours to keep a page', Number::make('lifetime')->min(0))
                ->instructions('0 keeps it until its content changes.'),
            Field::make('Maximum pages for each site', Number::make('maxPages')->min(1)),
            Field::make('Add the date to the HTML', Lightswitch::make('timestamp'))
                ->instructions('A comment at the end of each saved page.'),
        ];
    }

    /** @return list<Field> */
    private function generation(): array
    {
        return [
            Field::make('How pages are generated', self::choice('generator', array_map(
                fn (string $name): array => ['value' => $name, 'label' => self::GENERATORS[$name] ?? $name],
                array_keys($this->drivers->generators()),
            ))),
            Field::make('Pages at the same time', Number::make('concurrency')->min(1)->max(20)),
            Field::make('Seconds to wait for a page', Number::make('generateTimeout')->min(1)->max(40)),
            Field::make('More pages', $this->rows('extraUris', 'uri', 'Page', 'search'))
                ->instructions('Craft knows the pages of the entries. Add here the ones that come from templates or routes.'),
        ];
    }

    /** @return list<Field> */
    private function proxy(): array
    {
        $options = [['value' => 'none', 'label' => 'None']];

        foreach ($this->drivers->purgers() as $name => $class) {
            $options[] = ['value' => $name, 'label' => $class::label()];
        }

        return [
            Field::make('Proxy', self::choice('purger', $options))
                ->instructions('A service in front of the site that keeps its pages, and that has to forget them when they change.'),
            Field::make('Seconds that the proxy keeps a page', Number::make('proxyLifetime')->min(0)),
            Field::make('Cloudflare zone ID', Text::make('cloudflareZone')->monospace()),
            Field::make('Cloudflare API token', Text::make('cloudflareToken')->monospace())
                ->instructions('The name of an environment variable, such as `$CLOUDFLARE_API_TOKEN`. The token needs the “Cache Purge” permission of the zone.'),
        ];
    }

    /** @return list<Field> */
    private function advanced(): array
    {
        return [
            Field::make('Seconds that browsers keep a page', Number::make('browserLifetime')->min(0))
                ->instructions('Nothing can remove a page from a browser. With 0 it asks each time, and only downloads what changed.'),
            Field::make('Cookies of visitors with their own content', Textarea::make('bypassCookies')->rows(3)->monospace())
                ->instructions('One in each line. Visitors with the session cookie of the site never get a saved page.'),
            Field::make('Request headers that ask for something else', Textarea::make('bypassHeaders')->rows(3)->monospace())
                ->instructions('One in each line. Requests with them never get a saved page. The ones of htmx, Turbo, Inertia, Livewire and Unpoly are already known.'),
            Field::make('Request headers of your proxies', Textarea::make('proxyHeaders')->rows(3)->monospace())
                ->instructions('A request with a header that is not known does not save its page. List here the ones that something in front of the site adds and that do not change the pages.'),
            Field::make('Response headers that can be lost', Textarea::make('droppedHeaders')->rows(3)->monospace())
                ->instructions('A page with a header such as `X-Frame-Options`, `Content-Security-Policy` or `X-Robots-Tag` is not saved, because its file cannot send it. List here the ones that the web server already sends, or that do not matter.'),
            Field::make('Key to refresh from other systems', Text::make('apiKey')->monospace())
                ->instructions('The name of an environment variable, such as `$PEAK_CACHE_API_KEY`. Its value needs 32 characters or more. Without it, nobody can refresh from outside.'),
        ];
    }

    /** @param list<array{value: string, label: string}> $options */
    private static function choice(string $name, array $options): Control
    {
        return Choice::make($name)->options($options)->withoutPlaceholder();
    }

    private function rows(string $name, string $key, string $label, string $placeholder): Control
    {
        $sites = ['' => 'All', ...Sites::getAllSites(true)->mapWithKeys(fn (Site $site): array => [(string) $site->uid => $site->getName()])->all()];

        return Table::make($name)
            ->columns([
                'site' => ['heading' => 'Site', 'type' => 'select', 'options' => $sites],
                $key => ['heading' => $label, 'type' => 'singleline', 'code' => true, 'placeholder' => $placeholder],
            ])
            ->allowAdd()
            ->allowDelete()
            ->addRowLabel('Add a row');
    }
}
