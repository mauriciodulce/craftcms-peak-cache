<?php

use CraftCms\Cms\Cache\CacheDependencyCollector;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use MauricioDulce\PeakCache\Models\Page;
use MauricioDulce\PeakCache\PendingChanges;
use MauricioDulce\PeakCache\Support\LostHeaders;

it('does not save what a body asked for', function (array $server) {
    page('search', fn (): string => 'Results for '.e(request('q', 'nothing')));

    $this->call('GET', 'https://localhost/search', [], [], [], ['HTTP_ACCEPT' => 'text/html', ...$server], '{"q":"evil"}')->assertHeader('X-Peak-Cache', 'skip; header');

    $this->get('https://localhost/search')->assertHeader('X-Peak-Cache', 'saved')->assertDontSee('evil');
})->with([
    'JSON' => [['CONTENT_TYPE' => 'application/json']],
    'no type' => [[]],
]);

it('does not save what an unusual header asked for', function (array $headers) {
    page('list', fn (): string => 'Full page');

    $this->get('https://localhost/list', $headers)->assertHeader('X-Peak-Cache', 'skip; header');
    expect(Page::query()->count())->toBe(0);
})->with([
    'htmx' => [['HX-Request' => 'true']],
    'Turbo' => [['Turbo-Frame' => 'main']],
    'PJAX' => [['X-PJAX' => 'true']],
    'Livewire' => [['X-Livewire' => '1']],
    'one that nobody knows' => [['X-Tenant' => 'other']],
    'a script' => [['Sec-Fetch-Dest' => 'empty']],
    'a frame' => [['Sec-Fetch-Dest' => 'iframe']],
    'a type and no body' => [['Content-Type' => 'application/json']],
    'a length' => [['Content-Length' => '12']],
    'chunks' => [['Transfer-Encoding' => 'chunked']],
    'an image' => [['Accept' => 'image/png']],
]);

it('saves for a browser behind a proxy', function () {
    page('about');
    settings(['proxyHeaders' => 'X-Edge']);

    $this->get('https://localhost/about', [
        'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        'Accept-Language' => 'en',
        'Referer' => 'https://example.com/',
        'Sec-Fetch-Dest' => 'document',
        'Sec-CH-UA-Mobile' => '?0',
        'CF-Ray' => 'abc',
        'X-Forwarded-For' => '192.0.2.1',
        'X-Edge' => '1',
    ])->assertHeader('X-Peak-Cache', 'saved');
});

it('knows an environment variable that looks like a header', function () {
    page('about');
    putenv('HTTP_EXPOSE=80');

    try {
        $this->get('https://localhost/about', ['Expose' => '81'])->assertHeader('X-Peak-Cache', 'skip; header');
        putenv('HTTP_HX_REQUEST=true');
        $this->get('https://localhost/about', ['HX-Request' => 'true'])->assertHeader('X-Peak-Cache', 'skip; header');
        putenv('GATEWAY_INTERFACE=CGI/1.1');
        $this->get('https://localhost/about', ['Expose' => '80'])->assertHeader('X-Peak-Cache', 'skip; header');
        putenv('GATEWAY_INTERFACE');
        $this->get('https://localhost/about', ['Expose' => '80'])->assertHeader('X-Peak-Cache', 'saved');
    } finally {
        putenv('HTTP_EXPOSE');
        putenv('HTTP_HX_REQUEST');
        putenv('GATEWAY_INTERFACE');
    }
});

it('leaves out a usual header when the site says so', function () {
    page('about');
    settings(['bypassHeaders' => 'Save-Data']);

    $this->get('https://localhost/about', ['Save-Data' => 'on'])->assertHeader('X-Peak-Cache', 'skip; header');
});

it('says which header a page would lose', function () {
    page('about', fn () => response('Hello')->header('X-Frame-Options', 'DENY')->header('Link', '</a.css>; rel=preload'));

    foreach ([1, 2] as $visit) {
        $response = $this->get('https://localhost/about')->assertHeader('X-Frame-Options', 'DENY');
        expect(strtolower((string) $response->headers->get('X-Peak-Cache')))->toBe('skip; response-header=x-frame-options,link');
    }

    expect(array_map(strtolower(...), LostHeaders::seen()))->toBe(['x-frame-options', 'link']);
});

it('knows what a page shows also outside the routes of Craft', function (Closure $response) {
    $entry = entry('Old');
    $expiry = now('UTC')->addHour()->startOfMinute();
    DB::table('entries')->where('id', $entry->id)->update(['expiryDate' => $expiry]);
    Route::get('plain', fn () => $response((string) Entry::find()->id($entry->id)->one()?->title));
    $this->get('https://localhost/plain')->assertHeader('X-Peak-Cache', 'saved');
    expect(saved('https://localhost/plain')?->dateExpires?->getTimestamp())->toBe($expiry->getTimestamp());

    $entry = Entry::find()->id($entry->id)->one();
    $entry->title = 'New';
    Elements::saveElement($entry);
    app(PendingChanges::class)->flush();

    $this->get('https://localhost/plain')->assertSee('New');
})->with([
    'its own cache headers' => [fn (string $title) => response($title)->setPublic()->setMaxAge(60)],
]);

it('does not save what was only valid once', function () {
    Route::get('plain', function () {
        app(CacheDependencyCollector::class)->expireNow();

        return response('Hello')->setPublic()->setMaxAge(60);
    });

    $this->get('https://localhost/plain')->assertHeader('X-Peak-Cache', 'skip; expired');
});

it('does not save a page with the prefix of another address in its links', function () {
    TrustProxies::at('*');
    page('about', fn (): string => url('contact'));

    try {
        $this->get('https://localhost/about', ['X-Forwarded-Prefix' => '/evil'])->assertSee('evil');
    } finally {
        TrustProxies::flushState();
    }

    $this->get('https://localhost/about')->assertHeader('X-Peak-Cache', 'saved')->assertDontSee('evil');

    $this->call('GET', 'https://localhost/sub/about', server: ['SCRIPT_NAME' => '/sub/index.php', 'SCRIPT_FILENAME' => public_path('sub/index.php')])->assertOk()->assertHeader('X-Peak-Cache', 'skip; address');
    expect(Page::query()->pluck('url')->all())->toBe(['https://localhost/about']);
});

it('does not save a plain route that says nothing about caching', function () {
    Route::get('plain', fn () => 'Hello');

    expect($this->get('https://localhost/plain')->headers->get('X-Peak-Cache'))->toStartWith('skip');
});

it('does not save while another request saves the same page', function () {
    page('about');
    $lock = Cache::lock('peak-cache:save:'.resolvePage('https://localhost/about')?->hash(), 30);
    $lock->get();

    $this->get('https://localhost/about')->assertHeader('X-Peak-Cache', 'skip; locked');
    expect(File::exists(pageFile('/about')))->toBeFalse();

    $lock->release();
    $this->get('https://localhost/about')->assertHeader('X-Peak-Cache', 'saved');
});

it('serves no page during maintenance, not even one that is still there', function () {
    page('about');
    $this->get('https://localhost/about');
    app()->maintenanceMode()->activate(['status' => 503]);

    try {
        $this->get('https://localhost/about')->assertStatus(503);
    } finally {
        app()->maintenanceMode()->deactivate();
    }
});

it('leaves the headers of the site alone when it does not save', function () {
    settings(['purger' => 'cloudflare']);
    page('feed', fn () => response('<rss/>', 200, ['Content-Type' => 'application/rss+xml', 'Cache-Control' => 'public, s-maxage=600']));

    expect($this->get('https://localhost/feed')->headers->get('Cache-Control'))->toContain('s-maxage=600');
});

it('answers that the browser already has the page', function () {
    page('about');
    $this->get('https://localhost/about');
    $tag = $this->get('https://localhost/about')->headers->get('ETag');

    expect($this->get('https://localhost/about', ['If-None-Match' => $tag])->assertStatus(304)->getContent())->toBe('');
});
