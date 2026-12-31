<?php

use CraftCms\Cms\Plugin\Plugins;
use CraftCms\Cms\ProjectConfig\ProjectConfig;
use CraftCms\Cms\Support\Url;
use Illuminate\Foundation\Events\MaintenanceModeEnabled;
use Illuminate\Support\Facades\File;
use MauricioDulce\PeakCache\PendingChanges;
use MauricioDulce\PeakCache\Plugin;
use MauricioDulce\PeakCache\Storage\PageFiles;

function saveSettings(array $settings)
{
    return test()->actingAs(admin())->postJson(Url::cpUrl('settings/plugins/craftcms-peak-cache'), ['settings' => [...Plugin::getInstance()->getSettings()->validationData(), ...$settings]]);
}

it('shows and saves the settings', function () {
    $this->actingAs(admin())->get(Url::cpUrl('settings/plugins/craftcms-peak-cache'))->assertOk()->assertSee('When content changes');

    saveSettings([
        'enabled' => '1',
        'refreshMode' => 'keepAndGenerate',
        'concurrency' => '5',
        'excluded' => ['row1' => ['site' => '', 'pattern' => '/account/*']],
    ])->assertOk();

    expect(app(ProjectConfig::class)->get('plugins.craftcms-peak-cache.settings'))
        ->toMatchArray(['enabled' => true, 'refreshMode' => 'keepAndGenerate', 'concurrency' => 5]);
    expect(Plugin::getInstance()->getSettings()->excluded)->toBe([['site' => '', 'pattern' => 'account/*']]);
});

it('refuses settings that would be dangerous', function (string $name, mixed $value) {
    saveSettings([$name => $value])->assertUnprocessable()->assertJsonValidationErrors("settings.{$name}");
})->with([
    ['folder', '../private'],
    ['folder', '/etc/cache'],
    ['folder', 'build'],
    ['folder', 'cache/../..'],
    ['cloudflareToken', 'the-token-itself'],
    ['apiKey', 'the-key-itself'],
    ['refreshMode', 'other'],
    ['maxPages', 0],
    ['bypassHeaders', 'X-*'],
    ['bypassCookies', 'a") { return 200; }'],
]);

it('removes the pages of the old folder when the settings change', function () {
    app(ProjectConfig::class)->set('plugins.craftcms-peak-cache.settings', ['enabled' => true, 'folder' => 'cache/old']);
    File::ensureDirectoryExists(public_path('cache/old/localhost'));
    File::put(public_path('cache/old/localhost/index.html'), 'Old');
    File::put(public_path('cache/old/'.PageFiles::MARK), '');

    app(ProjectConfig::class)->set('plugins.craftcms-peak-cache.settings', ['enabled' => true, 'folder' => 'cache/new']);
    app(PendingChanges::class)->flush();

    expect(File::exists(public_path('cache/old/localhost')))->toBeFalse();
});

it('removes the pages when nothing would keep them fresh', function (Closure $close) {
    page('about');
    $this->get('https://localhost/about');
    expect(File::exists(pageFile('/about')))->toBeTrue();

    $close();
    expect(File::exists(pageFile('/about')))->toBeFalse();
})->with([
    'offline' => [fn () => event(new MaintenanceModeEnabled)],
    'disabled' => [fn () => app(Plugins::class)->disablePlugin('craftcms-peak-cache')],
    'uninstalled' => [fn () => app(Plugins::class)->uninstallPlugin('craftcms-peak-cache')],
    'turned off' => [function () {
        app(ProjectConfig::class)->set('plugins.craftcms-peak-cache.settings', ['enabled' => false, 'folder' => 'cache/peak-cache']);
        settings(['enabled' => false]);
        app(PendingChanges::class)->flush();
    }],
    'the content model changed' => [function () {
        app(ProjectConfig::class)->set('system.name', 'Another name');
        app(PendingChanges::class)->flush();
    }],
]);
