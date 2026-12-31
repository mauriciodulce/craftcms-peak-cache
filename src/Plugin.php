<?php

namespace MauricioDulce\PeakCache;

use CraftCms\Cms\Cp\Data\NavItem;
use CraftCms\Cms\Plugin\Plugin as BasePlugin;
use CraftCms\Cms\Plugin\PluginSettings;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Ui\UiContext;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use MauricioDulce\PeakCache\Console\ClearCommand;
use MauricioDulce\PeakCache\Console\DeployCommand;
use MauricioDulce\PeakCache\Console\GenerateCommand;
use MauricioDulce\PeakCache\Console\PurgeCommand;
use MauricioDulce\PeakCache\Console\RefreshCommand;
use MauricioDulce\PeakCache\Console\RefreshExpiredCommand;
use MauricioDulce\PeakCache\Console\RulesCommand;
use MauricioDulce\PeakCache\Console\StatusCommand;
use MauricioDulce\PeakCache\Cp\SettingsScreen;
use MauricioDulce\PeakCache\Http\Middleware\CachePages;
use MauricioDulce\PeakCache\Listeners\WatchChanges;
use MauricioDulce\PeakCache\Listeners\WatchSite;
use MauricioDulce\PeakCache\Purgers\ProxyPurges;
use MauricioDulce\PeakCache\Storage\PageFiles;
use MauricioDulce\PeakCache\Utilities\CacheUtility;
use MauricioDulce\PeakCache\Widgets\CacheWidget;

/** @method Settings getSettings() */
class Plugin extends BasePlugin
{
    public bool $hasCpSection = true;

    public bool $hasCpSettings = true;

    public bool $hasReadOnlyCpSettings = true;

    protected array $utilities = [
        CacheUtility::class,
    ];

    protected array $widgets = [
        CacheWidget::class,
    ];

    protected array $commands = [
        ClearCommand::class,
        DeployCommand::class,
        GenerateCommand::class,
        PurgeCommand::class,
        RefreshCommand::class,
        RefreshExpiredCommand::class,
        RulesCommand::class,
        StatusCommand::class,
    ];

    private readonly string $assetVersion;

    /** @param Application $app */
    public function __construct($app)
    {
        parent::__construct($app);

        $this->assetVersion = substr(hash_file('xxh128', __DIR__.'/../resources/js/peak-cache.js') ?: '', 0, 8);
        $this->publishables = [__DIR__.'/../resources/js' => "{$this->assetVersion}/js"];
    }

    /** A saved page keeps the address of its version. */
    public function asset(string $path): string
    {
        return parent::asset("{$this->assetVersion}/{$path}");
    }

    public function register(): void
    {
        // Not a singleton: the settings can change in the process that saves them.
        $this->app->bind(Settings::class, fn (): Settings => self::getInstance()->getSettings());
        $this->app->singleton(Drivers::class);
        $this->app->scoped(PendingChanges::class);
    }

    public function boot(HttpKernel $kernel, ProjectConfig $projectConfig): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'craftcms-peak-cache');
        Blade::anonymousComponentPath(__DIR__.'/../resources/views/components', 'craftcms-peak-cache');
        Event::subscribe(WatchChanges::class);
        Event::subscribe(WatchSite::class);
        $path = ProjectConfig::PATH_PLUGINS.".{$this->handle}.settings";
        $projectConfig->onAdd($path, app(WatchSite::class)->settingsChanged(...));
        $projectConfig->onUpdate($path, app(WatchSite::class)->settingsChanged(...));
        $this->addMiddleware($kernel);
    }

    /** Right after the trusted proxies: the address has to be the real one. */
    private function addMiddleware(HttpKernel $kernel): void
    {
        $middleware = $kernel->getGlobalMiddleware();
        $trusts = array_filter($middleware, fn (string $class): bool => is_a($class, TrustProxies::class, true));
        $position = $trusts === [] ? 0 : array_key_last($trusts) + 1;
        array_splice($middleware, $position, 0, [CachePages::class]);
        $kernel->setGlobalMiddleware($middleware);
    }

    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('peak-cache:refresh-expired')->everyMinute()->withoutOverlapping(5)->onOneServer();
    }

    public function settingsUi(UiContext $context = new UiContext): Ui
    {
        return app(SettingsScreen::class)->ui();
    }

    public function getCpNavItem(): NavItem
    {
        $subnav = [new NavItem()->label('Overview')->href($this->handle)];

        if (Gate::check(Permissions::VIEW)) {
            $subnav = [
                ...$subnav,
                new NavItem()->label('Pages')->href("{$this->handle}/pages"),
                new NavItem()->label('Tags')->href("{$this->handle}/tags"),
                new NavItem()->label('Parameters')->href("{$this->handle}/parameters"),
                new NavItem()->label('Server rules')->href("{$this->handle}/rules"),
            ];
        }

        return new NavItem()->label('Cache')->href($this->handle)->icon('gauge-high')->subnav($subnav);
    }

    protected function getPermissions(): array
    {
        return Permissions::all();
    }

    protected function getCacheOptions(): array
    {
        return ['peak-cache' => [
            'label' => 'Page cache',
            'info' => 'The saved pages of every site',
            'action' => fn () => app(Refresher::class)->clear(),
        ]];
    }

    /** The web server would keep serving the files. */
    protected function beforeUninstall(): void
    {
        app(PageFiles::class)->clear();
        app(ProxyPurges::class)->everythingNow();
    }

    protected static function createSettings(): PluginSettings
    {
        return new Settings;
    }
}
