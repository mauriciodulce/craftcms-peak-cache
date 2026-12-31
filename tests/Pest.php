<?php

use CraftCms\Cms\Database\Factories\EntryFactory;
use CraftCms\Cms\Database\Factories\UserFactory;
use CraftCms\Cms\Edition;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Sites;
use CraftCms\Cms\User\Models\User;
use CraftCms\Cms\User\UserPermissions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Route;
use MauricioDulce\PeakCache\Cp\CacheScreen;
use MauricioDulce\PeakCache\Data\PageUrl;
use MauricioDulce\PeakCache\Drivers;
use MauricioDulce\PeakCache\Generation;
use MauricioDulce\PeakCache\Jobs\GeneratePages;
use MauricioDulce\PeakCache\Jobs\PurgeProxy;
use MauricioDulce\PeakCache\Models\Page;
use MauricioDulce\PeakCache\PageUrls;
use MauricioDulce\PeakCache\Plugin;
use MauricioDulce\PeakCache\Tests\FakeGenerator;
use MauricioDulce\PeakCache\Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

/** @param array<string, mixed> $settings */
function settings(array $settings): void
{
    Plugin::getInstance()->getSettings()->setAttributes($settings);
}

/** A page of the site, on Craft's own middleware. */
function page(string $uri, Closure|string $content = '<p>Hello</p>'): void
{
    Route::middleware(['craft', 'craft.web'])->withLazySession()->get($uri, is_string($content) ? fn () => $content : $content);
}

function resolvePage(string $url): ?PageUrl
{
    return app(PageUrls::class)->fromUrl($url);
}

function saved(string $url): ?Page
{
    return Page::query()->where('url', $url)->cached()->first();
}

function pageFile(string $path): string
{
    return public_path("cache/peak-cache/localhost{$path}/index.html");
}

function primarySiteId(): int
{
    return (int) Sites::getPrimarySite()->id;
}

function entry(string $title = 'First'): Entry
{
    return EntryFactory::new()->title($title)->createElement();
}

/** A page that lists the titles of every entry. */
function listEntries(string $uri = 'news'): void
{
    page($uri, fn (): string => '<ul>'.Entry::find()->orderBy('title')->pluck('title')->map(fn ($title): string => "<li>{$title}</li>")->implode('').'</ul>');
}

/** A queue with a worker that only works when a test says so, and a generator that calls the test application. */
function withWorker(string $mode): void
{
    config(['queue.default' => 'database']);
    Bus::fake([GeneratePages::class, PurgeProxy::class]);
    app(Drivers::class)->addGenerator('test', FakeGenerator::class);
    settings(['refreshMode' => $mode, 'generator' => 'test']);
}

function generate(): void
{
    app(Generation::class)->run(10, fn () => null);
}

function signIn(): void
{
    test()->withCookie((string) config('session.cookie'), 'abc');
}

function admin(): User
{
    return User::query()->where('admin', true)->firstOrFail();
}

/** @param list<string> $permissions */
function signInWith(array $permissions): void
{
    Edition::set(Edition::Pro);
    $user = UserFactory::new()->create(['admin' => false]);
    app(UserPermissions::class)->saveUserPermissions($user->id, ['accessCp', ...$permissions]);

    // Craft signs out a session that changes user.
    test()->flushSession()->actingAs($user);
}

function actionUrl(string $action): string
{
    return CacheScreen::actionUrl($action);
}
