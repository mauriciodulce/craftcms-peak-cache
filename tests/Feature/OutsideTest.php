<?php

use CraftCms\Cms\Plugin\Plugins;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\View;
use MauricioDulce\PeakCache\GenerationToken;
use MauricioDulce\PeakCache\Generators\HttpGenerator;
use MauricioDulce\PeakCache\Jobs\GeneratePages;
use MauricioDulce\PeakCache\Jobs\PurgeProxy;
use MauricioDulce\PeakCache\Models\Page;
use MauricioDulce\PeakCache\Purgers\CloudflarePurger;
use MauricioDulce\PeakCache\Refresher;

const ZONE = '0123456789abcdef0123456789abcdef';

function useCloudflare(): void
{
    putenv('CLOUDFLARE_ZONE_ID='.ZONE);
    putenv('CLOUDFLARE_API_TOKEN=secret-token');
    settings(['purger' => 'cloudflare']);
}

afterEach(function () {
    putenv('CLOUDFLARE_ZONE_ID');
    putenv('CLOUDFLARE_API_TOKEN');
    putenv('PEAK_CACHE_API_KEY');
});

it('keeps the page of a form without a token, and gives the token apart', function () {
    page('contact', fn (): string => Blade::render('<form method="post"><x-craftcms-peak-cache::csrf /></form>'));

    $this->get('https://localhost/contact')->assertHeader('X-Peak-Cache', 'saved')
        ->assertSee('data-peak-cache-token="/peak-cache/token"', false);
    $response = $this->get('https://localhost/peak-cache/token')->assertOk();

    expect($response->json('token'))->toBe(session()->token())
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->getCookies())->not->toBe([]);
});

it('gives each visitor their part of a saved page, without a session', function () {
    $folder = public_path('views');
    File::ensureDirectoryExists($folder);
    File::put("{$folder}/part.blade.php", 'Hello {{ $name }}');
    View::addLocation($folder);
    page('about', fn (): string => Blade::render('<x-craftcms-peak-cache::dynamic view="part" :data="[\'name\' => \'Zzyzx\']" class="mt-8">Loading</x-craftcms-peak-cache::dynamic>'));

    $html = $this->get('https://localhost/about')->assertHeader('X-Peak-Cache', 'saved')->assertSee('Loading')->assertDontSee('Zzyzx')->getContent();
    preg_match('/include="([^"]+)"/', $html, $match);

    $response = $this->get('https://localhost'.html_entity_decode($match[1]))->assertOk()->assertJsonPath('html', 'Hello Zzyzx');
    expect($response->headers->getCookies())->toBe([])->and($response->headers->get('Cache-Control'))->toContain('no-store');
    $this->get('https://localhost/peak-cache/include?part=abc')->assertStatus(400);
    $this->get('https://localhost/peak-cache/include?part='.rawurlencode(Crypt::encryptString('abc|def')))->assertStatus(400);
    $this->get('https://localhost/peak-cache/include?part='.rawurlencode(Crypt::encryptString('["part",[]]')))->assertStatus(400);
    expect(Page::query()->count())->toBe(1);
});

it('refreshes for another system that has the key', function () {
    page('about');
    $this->get('https://localhost/about');
    $this->postJson('https://localhost/peak-cache/api/refresh')->assertNotFound();

    putenv('PEAK_CACHE_API_KEY=short');
    $this->postJson('https://localhost/peak-cache/api/refresh', [], ['Authorization' => 'Bearer short'])->assertNotFound();

    $key = str_repeat('k', 32);
    putenv("PEAK_CACHE_API_KEY={$key}");
    $this->postJson('https://localhost/peak-cache/api/refresh')->assertUnauthorized();
    $this->postJson('https://localhost/peak-cache/api/refresh', [], ['Authorization' => 'Bearer '.str_repeat('x', 32)])->assertUnauthorized();
    expect(File::exists(pageFile('/about')))->toBeTrue();

    $this->postJson('https://localhost/peak-cache/api/refresh', ['urls' => ['https://localhost/a*']], ['Authorization' => "Bearer {$key}"])->assertOk()->assertJson(['pages' => 1]);
    expect(File::exists(pageFile('/about')))->toBeFalse();
    $this->postJson('https://localhost/peak-cache/api/clear', ['site' => 'nope'], ['Authorization' => "Bearer {$key}"])->assertStatus(422);
    $this->postJson('https://localhost/peak-cache/api/clear', [], ['Authorization' => "Bearer {$key}"])->assertOk();
});

it('tells Cloudflare which pages changed', function () {
    useCloudflare();
    Http::fake(['api.cloudflare.com/*' => Http::response(['success' => true])]);

    app(CloudflarePurger::class)->purge(array_map(fn (int $n): string => "https://localhost/{$n}", range(1, 31)));
    app(CloudflarePurger::class)->purgeEverything();

    Http::assertSentCount(3);
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.cloudflare.com/client/v4/zones/'.ZONE.'/purge_cache'
        && $request->hasHeader('Authorization', 'Bearer secret-token')
        && ($request['files'] ?? null) === ['https://localhost/31']);
    Http::assertSent(fn (Request $request): bool => ($request['purge_everything'] ?? null) === true);
});

it('empties the proxy before the plugin goes', function (string $method) {
    useCloudflare();
    Http::fake(['api.cloudflare.com/*' => Http::response(['success' => true])]);

    app(Plugins::class)->{$method}('craftcms-peak-cache');

    Http::assertSent(fn (Request $request): bool => ($request['purge_everything'] ?? null) === true);
})->with(['disablePlugin', 'uninstallPlugin']);

it('fails without showing the token', function () {
    useCloudflare();
    Http::fake(['*' => Http::response(['success' => false, 'errors' => [['message' => 'Authentication error']]], 403)]);

    expect(fn () => app(CloudflarePurger::class)->purgeEverything())->toThrow(RuntimeException::class, 'Cloudflare answered 403: Authentication error');
    $this->artisan('peak-cache:purge', ['--test' => true])->expectsOutputToContain('Authentication error')->doesntExpectOutputToContain('secret-token')->assertFailed();
});

it('asks the proxy to keep a page only when it can remove it', function () {
    page('about');
    expect($this->get('https://localhost/about')->headers->get('Cache-Control'))->not->toContain('s-maxage');
    app(Refresher::class)->flush();
    useCloudflare();
    Http::fake(['*' => Http::response(['success' => true])]);

    expect($this->get('https://localhost/about')->headers->get('Cache-Control'))->toContain('s-maxage=86400')
        ->and($this->get('https://localhost/about')->headers->get('Cache-Control'))->toContain('s-maxage=86400')
        ->and($this->get('https://localhost/about?utm_source=a')->assertHeader('X-Peak-Cache', 'hit')->headers->get('Cache-Control'))->not->toContain('s-maxage');
});

it('does not ask the proxy to keep a page that was not saved', function () {
    useCloudflare();
    page('about', fn () => response('Hello')->header('X-Robots-Tag', 'noindex'));

    expect($this->get('https://localhost/about')->headers->get('Cache-Control'))->not->toContain('s-maxage');
});

it('purges when a page is removed and when it is generated', function () {
    useCloudflare();
    withWorker('keepAndGenerate');
    page('about');
    $this->get('https://localhost/about');

    app(Refresher::class)->refreshUrls(['https://localhost/about']);
    Bus::assertNotDispatched(PurgeProxy::class);
    generate();
    Bus::assertDispatched(PurgeProxy::class, fn (PurgeProxy $job): bool => $job->urls === ['https://localhost/about']);

    app(Refresher::class)->clear();
    Bus::assertDispatched(PurgeProxy::class, fn (PurgeProxy $job): bool => $job->urls === null);
});

it('visits the pages with a token for each one', function () {
    Http::fake([
        'https://localhost/a' => Http::response('', 200, ['X-Peak-Cache' => 'saved']),
        'https://localhost/b' => Http::response('', 500, ['X-Peak-Cache' => 'skip; status']),
        'https://localhost/c' => Http::failedConnection(),
    ]);

    $pages = app(HttpGenerator::class)->generate(['https://localhost/a', 'https://localhost/b', 'https://localhost/c'], 5);

    expect($pages['https://localhost/a']->isSaved())->toBeTrue()
        ->and($pages['https://localhost/b']->status)->toBe(500)
        ->and($pages['https://localhost/c']->status)->toBeNull();
    Http::assertSent(fn (Request $request): bool => $request->hasHeader(GenerationToken::HEADER, GenerationToken::for($request->url())));
});

it('only believes the token of the generator', function () {
    page('about');
    $this->get('https://localhost/about');

    $this->get('https://localhost/about', [GenerationToken::HEADER => 'abc'])->assertHeader('X-Peak-Cache', 'hit');
    $this->get('https://localhost/about', [GenerationToken::HEADER => GenerationToken::for('https://localhost/other')])->assertHeader('X-Peak-Cache', 'hit');
    $this->get('https://localhost/about', [GenerationToken::HEADER => GenerationToken::for('https://localhost/about')])->assertHeader('X-Peak-Cache', 'saved');
});

it('works from the console', function () {
    withWorker('clearAndGenerate');
    page('about');
    page('contact');
    $this->get('https://localhost/about');
    settings(['extraUris' => [['site' => '', 'uri' => 'contact']]]);

    $this->artisan('peak-cache:deploy')->assertSuccessful();
    expect(Page::query()->cached()->count())->toBe(2);
    Bus::assertNotDispatched(GeneratePages::class);

    $this->artisan('peak-cache:status')->expectsOutputToContain('Craft test site')->assertSuccessful();
    $this->artisan('peak-cache:refresh', ['--url' => ['https://localhost/about'], '--site' => 'default'])->assertFailed();
    $this->artisan('peak-cache:refresh', ['--url' => ['https://localhost/about']])->expectsOutputToContain('Pages: 1.')->assertSuccessful();
    $this->artisan('peak-cache:generate', ['--queue' => true])->assertSuccessful();
    Bus::assertDispatched(GeneratePages::class);
    $this->artisan('peak-cache:clear', ['--site' => 'nope'])->assertFailed();
    $this->artisan('peak-cache:clear', ['--flush' => true])->assertSuccessful();
    expect(Page::query()->count())->toBe(0);

    foreach (['nginx', 'apache', 'litespeed', 'caddy'] as $server) {
        $this->artisan('peak-cache:rules', ['server' => $server])->expectsOutputToContain('Peak Cache')->assertSuccessful();
    }

    $this->artisan('peak-cache:rules', ['server' => 'iis'])->assertFailed();
});
