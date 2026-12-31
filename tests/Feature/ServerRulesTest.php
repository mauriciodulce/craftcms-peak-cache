<?php

use CraftCms\Cms\Cms;
use CraftCms\Cms\Database\Factories\SiteFactory;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Support\Facades\File;
use MauricioDulce\PeakCache\ServerRules\ServerRules;

/** For `tests/servers/run.sh`, which tries them in the real servers. */
function writeRules(string $name): array
{
    $rules = app(ServerRules::class)->all();
    $folder = getenv('PEAK_CACHE_RULES');

    if (is_string($folder)) {
        File::ensureDirectoryExists("{$folder}/{$name}");
        collect($rules)->each(fn (string $text, string $server) => File::put("{$folder}/{$name}/{$server}", $text));
    }

    return $rules;
}

beforeEach(fn () => config(['session.cookie' => 'site_session']));

it('has the values of the site', function () {
    settings(['bypassCookies' => 'member_*', 'bypassHeaders' => 'X-Tenant', 'browserLifetime' => 60]);

    foreach (writeRules('default') as $rules) {
        expect($rules)->toContain('site_session')->toContain('remember_[^=;]*')->toContain('member_[^=;]*')
            ->toContain('utm_[A-Za-z0-9_~-]*')->toContain('max-age=60')->toContain('/cache/peak-cache')->not->toContain('__q');
    }
});

it('has the pages with parameters', function () {
    settings(['queryMode' => 'separate', 'separateParams' => 'category', 'brotli' => true]);

    foreach (writeRules('separate') as $rules) {
        expect($rules)->toContain('__q');
    }
});

it('never ignores a token', function () {
    settings(['queryMode' => 'ignore']);

    foreach (writeRules('ignore') as $rules) {
        expect($rules)->toContain('(token|siteToken|action|');
    }
});

it('leaves the ignored parameters to PHP when there is a proxy', function () {
    settings(['purger' => 'cloudflare']);

    foreach (writeRules('proxy') as $rules) {
        expect($rules)->not->toContain('utm_')->toContain('s-maxage=86400');
    }
});

it('knows the sites in a folder, and the last slash', function () {
    SiteFactory::new()->create(['handle' => 'fr', 'baseUrl' => 'https://localhost/fr/', 'hasUrls' => true, 'enabled' => true, 'primary' => false]);
    Sites::refreshSites();
    Cms::config()->routing->addTrailingSlashesToUrls = true;

    foreach (writeRules('folder') as $rules) {
        expect($rules)->toContain('^(/fr)/?$')->toContain('[^/]$');
    }

    expect(resolvePage('https://localhost/fr')?->folder())->toBe('localhost/fr')
        ->and(resolvePage('https://localhost/fr/')?->hash())->toBe(resolvePage('https://localhost/fr')?->hash())
        ->and(resolvePage('https://localhost/fr/news/')?->site->handle)->toBe('fr')
        ->and(resolvePage('https://localhost/french/')?->site->handle)->toBe('default');
});

it('does not cache two sites that share their files', function () {
    SiteFactory::new()->create(['handle' => 'other', 'baseUrl' => 'https://localhost:8443/', 'hasUrls' => true, 'enabled' => true, 'primary' => false]);
    Sites::refreshSites();

    expect(resolvePage('https://localhost/about'))->toBeNull();
});
