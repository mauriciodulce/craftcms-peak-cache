<?php

use CraftCms\Cms\Edition;
use CraftCms\Cms\Support\Facades\CacheDependencyCollector;
use CraftCms\Cms\Support\Url;
use CraftCms\Cms\Utility\Utilities\ClearCaches;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\File;
use MauricioDulce\PeakCache\Enums\SkipReason;
use MauricioDulce\PeakCache\Jobs\GeneratePages;
use MauricioDulce\PeakCache\Models\Page;
use MauricioDulce\PeakCache\PendingChanges;
use MauricioDulce\PeakCache\Permissions;
use MauricioDulce\PeakCache\Widgets\CacheWidget;

const SECTION = 'accessPlugin-craftcms-peak-cache';
const ACTIONS = [
    'refresh' => Permissions::REFRESH,
    'refresh-page' => Permissions::REFRESH,
    'refresh-expired' => Permissions::REFRESH,
    'refresh-urls' => Permissions::REFRESH,
    'refresh-tags' => Permissions::REFRESH,
    'generate' => Permissions::GENERATE,
    'clear' => Permissions::CLEAR,
    'flush' => Permissions::CLEAR,
    'purge' => Permissions::PURGE,
    'test-purger' => Permissions::PURGE,
];

function saveAbout(): Page
{
    page('about', function (): string {
        CacheDependencyCollector::addTags(['my-plugin:nav', 'element::1']);

        return 'Hello';
    });
    test()->get('https://localhost/about')->assertHeader('X-Peak-Cache', 'saved');

    return saved('https://localhost/about');
}

it('shows the state of the cache and its pages', function () {
    $page = saveAbout();
    $this->actingAs(admin());

    $this->get(route('craftcms-peak-cache.index'))->assertOk()->assertSee('Refresh every page')->assertSee('The scheduler has not run');
    $this->get(route('craftcms-peak-cache.pages'))->assertOk();
    $this->get(route('craftcms-peak-cache.pages.show', $page->id))->assertOk()->assertSee('my-plugin:nav')->assertSee('Element 1');
    $this->get(route('craftcms-peak-cache.tags'))->assertOk()->assertSee('my-plugin:nav');
    $this->get(route('craftcms-peak-cache.params'))->assertOk();
    $this->get(route('craftcms-peak-cache.rules'))->assertOk()->assertSee('gzip_static');
    $this->get(Url::cpUrl('utilities/peak-cache'))->assertOk()->assertSee('Refresh every page');
});

it('finds the pages by address, tag, parameter and problem', function () {
    saveAbout();
    settings(['queryMode' => 'separate', 'separateParams' => 'category']);
    page('news');
    $this->get('https://localhost/news?category=1')->assertHeader('X-Peak-Cache', 'saved');
    Page::query()->where('uri', 'news')->update(['skipped' => SkipReason::SetCookie]);
    $this->actingAs(admin());

    $find = fn (array $query, array $body = []): array => array_column(array_column(
        $this->postJson(route('craftcms-peak-cache.pages.data', $query), $body)->assertOk()->json('data'), 'url',
    ), 'label');

    expect($find([]))->toHaveCount(2)
        ->and($find([], ['search' => 'about']))->toBe(['https://localhost/about'])
        ->and($find([], ['search' => '%']))->toBe([])
        ->and($find(['tag' => 'my-plugin:nav']))->toBe(['https://localhost/about'])
        ->and($find(['param' => 'category']))->toBe(['https://localhost/news?category=1'])
        ->and($find(['param' => 'cat']))->toBe([])
        ->and($find(['skipped' => 1]))->toBe(['https://localhost/news?category=1'])
        ->and($find([], ['sort' => [['field' => 'url', 'direction' => 'desc']]])[0])->toBe('https://localhost/news?category=1');
});

it('lets each permission do its part and nothing else', function (string $action, string $permission) {
    // It changes the project config, and with it every page.
    Edition::set(Edition::Pro);
    app(PendingChanges::class)->flush();
    $page = saveAbout();
    withWorker('clearAndGenerate');
    $body = ['id' => $page->id, 'urls' => 'https://localhost/*', 'tags' => 'my-plugin:nav'];

    $this->postJson(actionUrl($action), $body)->assertUnauthorized();
    $this->postJson("https://localhost/actions/craftcms-peak-cache/{$action}", $body)->assertStatus(401);

    signInWith([SECTION, ...array_diff(array_unique(ACTIONS), [$permission])]);
    $this->postJson(actionUrl($action), $body)->assertForbidden();
    expect(File::exists(pageFile('/about')))->toBeTrue();

    signInWith([$permission]);
    expect($this->postJson(actionUrl($action), $body)->status())->toBe($action === 'test-purger' ? 400 : 200);
})->with(array_map(fn (string $action, string $permission): array => [$action, $permission], array_keys(ACTIONS), ACTIONS));

it('hides the pages from who cannot see them', function (string $route) {
    $page = saveAbout();
    signInWith([SECTION]);

    $this->getJson(route('craftcms-peak-cache.index'))->assertOk()->assertDontSee('Remove every page');
    $this->getJson(route("craftcms-peak-cache.{$route}", $route === 'pages.show' ? $page->id : []))->assertForbidden();
})->with(['pages', 'pages.show', 'tags', 'params', 'rules']);

it('does what the buttons say', function () {
    saveAbout();
    $this->actingAs(admin());

    $this->postJson(actionUrl('refresh-tags'), ['tags' => ''])->assertUnprocessable();
    $this->postJson(actionUrl('refresh-tags'), ['tags' => "my-plugin:nav\n"])->assertOk()->assertJsonPath('message', '1 page removed. Each one is saved again on its next visit.');
    expect(File::exists(pageFile('/about')))->toBeFalse();
    $this->postJson(actionUrl('generate'))->assertStatus(400);

    withWorker('clearAndGenerate');
    $this->postJson(actionUrl('generate'), ['site' => primarySiteId()])->assertOk()->assertJsonPath('message', 'Pages in the queue: 1.');
    Bus::assertDispatched(GeneratePages::class);
    $this->postJson(actionUrl('clear'), ['site' => 999])->assertNotFound();

    $this->postJson(actionUrl('flush'))->assertOk();
    expect(Page::query()->count())->toBe(0);
});

it('clears with the caches of Craft', function () {
    saveAbout();
    ClearCaches::clear(['peak-cache']);

    expect(File::exists(pageFile('/about')))->toBeFalse();
});

it('shows a widget', function () {
    $this->actingAs(admin());

    expect(app(CacheWidget::class)->props()['html'])->toContain('Refresh every page')->toContain('Craft test site');
});
