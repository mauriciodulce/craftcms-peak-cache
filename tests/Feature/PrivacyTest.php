<?php

use CraftCms\Cms\Support\Facades\ResponseHeaders;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\Support\Url;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use MauricioDulce\PeakCache\Models\Page;

function expectNothingSaved(): void
{
    expect(Page::query()->count())->toBe(0)
        ->and(File::isDirectory(public_path('cache/peak-cache')))->toBeFalse();
}

it('neither saves nor serves a page to a visitor with a session', function () {
    page('about', fn (Request $request): string => $request->hasCookie((string) config('session.cookie')) ? 'Private' : 'Public');
    signIn();

    $this->get('https://localhost/about')->assertSee('Private')->assertHeader('X-Peak-Cache', 'skip; cookie');
    expectNothingSaved();

    $this->flushSession();
    $this->defaultCookies = [];
    $this->get('https://localhost/about')->assertSee('Public')->assertHeader('X-Peak-Cache', 'saved');

    signIn();
    $this->get('https://localhost/about')->assertSee('Private');
});

it('leaves out the cookies of a remembered user and those of the settings', function (string $name) {
    page('about');
    settings(['bypassCookies' => "member\ncart_*"]);

    $this->withCookie($name, '1')->get('https://localhost/about')->assertHeader('X-Peak-Cache', 'skip; cookie');
    expectNothingSaved();
})->with(['remember_craft_59ba36', 'member', 'cart_items']);

it('does not save what is private in the response', function (string $reason, Closure $content) {
    page('about', $content);

    expect(strtok((string) $this->get('https://localhost/about')->headers->get('X-Peak-Cache'), '='))->toBe("skip; {$reason}");
    expectNothingSaved();
})->with([
    'the session token' => ['set-cookie', fn () => '<input value="'.csrf_token().'">'],
    'a cookie' => ['set-cookie', fn () => response('Hello')->cookie('visits', '1')],
    'something in the session' => ['set-cookie', function () {
        session(['name' => 'Zzyzx']);

        return 'Hello';
    }],
    'no-store' => ['uncacheable', function () {
        ResponseHeaders::cacheControl()->preventCaching();

        return 'Hello';
    }],
    'private' => ['uncacheable', fn () => response('Hello')->setPrivate()->setMaxAge(60)],
    'a stream' => ['content-type', fn () => response()->stream(fn () => print ('Hello'), 200, ['Content-Type' => 'text/html'])],
    'JSON' => ['content-type', fn () => response()->json(['a' => 1])],
    'another charset' => ['content-type', fn () => response('Hello', 200, ['Content-Type' => 'text/html; charset=ISO-8859-1'])],
    'an error' => ['status', fn () => response('Hello', 500)],
    'not found' => ['status', fn () => response('Hello', 404)],
    'a redirect' => ['status', fn () => redirect('/')],
    'nothing' => ['content-type', fn () => response('')],
    'a policy header' => ['response-header', fn () => response('Hello')->header('Content-Security-Policy', "script-src 'nonce-abc'")],
    'a robots header' => ['response-header', fn () => response('Hello')->header('X-Robots-Tag', 'noindex')],
    'a header it varies by' => ['response-header', fn () => response('Hello')->setVary('Accept-Language')],
]);

it('saves a page without a header that the site says it can lose', function () {
    page('about', fn () => response('Hello')->header('X-Robots-Tag', 'noindex'));
    settings(['droppedHeaders' => 'x-robots-tag']);

    $this->get('https://localhost/about')->assertHeader('X-Peak-Cache', 'saved');
});

it('leaves out the requests that can get another answer', function (array $headers) {
    page('about');

    $this->get('https://localhost/about', $headers)->assertHeader('X-Peak-Cache', 'skip; header');
    expectNothingSaved();
})->with([
    [['Authorization' => 'Basic abc']],
    [['X-Craft-Site' => 'default']],
    [['Precognition' => 'true']],
    [['X-Requested-With' => 'XMLHttpRequest']],
    [['Accept' => 'application/json']],
]);

it('leaves out previews and tokens', function (string $query) {
    page('about');
    settings(['queryMode' => 'ignore']);
    $this->get('https://localhost/about')->assertHeader('X-Peak-Cache', 'saved');

    expect($this->get("https://localhost/about?{$query}")->headers->get('X-Peak-Cache'))->not->toBe('hit');
})->with(['token=abc', 'siteToken=abc', 'x-craft-preview=abc', 'x-craft-live-preview=abc', 'action=foo', 'page=2', '%74oken=abc', 'token[]=a', 'site%54oken=a']);

it('leaves out the control panel, the actions and other methods', function () {
    page('about');
    Route::post('about', fn () => 'Posted');

    $this->get(Url::cpUrl('login'))->assertHeader('X-Peak-Cache', 'skip; panel');
    $this->get('https://localhost/actions/users/session-info')->assertHeader('X-Peak-Cache', 'skip; panel');
    $this->post('https://localhost/about');
    $this->call('HEAD', 'https://localhost/about')->assertOk();
    expectNothingSaved();
});

it('answers HEAD with the headers of the saved page', function () {
    page('about');
    $this->get('https://localhost/about');

    expect($this->call('HEAD', 'https://localhost/about')->assertHeader('X-Peak-Cache', 'hit')->getContent())->toBe('');
});

it('does not save when Craft answers with another site', function () {
    page('about', function () {
        $other = clone Sites::getPrimarySite();
        $other->id = 99;
        Sites::partialMock()->shouldReceive('getCurrentSite')->andReturn($other);

        return 'Hello';
    });

    $this->get('https://localhost/about')->assertHeader('X-Peak-Cache', 'skip; other-site');
    expectNothingSaved();
});

it('does nothing when it is off or the site is offline', function () {
    page('about');
    settings(['enabled' => false]);

    $this->get('https://localhost/about')->assertOk();
    expectNothingSaved();
});
