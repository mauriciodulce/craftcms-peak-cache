<?php

use CraftCms\Cms\Cache\CacheInvalidator;
use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\CacheDependencyCollector;
use CraftCms\Cms\Support\Facades\Drafts;
use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use MauricioDulce\PeakCache\Changes;
use MauricioDulce\PeakCache\Data\GeneratedPage;
use MauricioDulce\PeakCache\Generation;
use MauricioDulce\PeakCache\Jobs\GeneratePages;
use MauricioDulce\PeakCache\Models\Page;
use MauricioDulce\PeakCache\PendingChanges;
use MauricioDulce\PeakCache\Refresher;
use MauricioDulce\PeakCache\Tests\FakeGenerator;

/** What happens at the end of the request that saves. */
function finishRequest(): void
{
    app(PendingChanges::class)->flush();
}

it('refreshes only the pages that show the entry', function () {
    $entry = entry('Old title');
    $other = entry('Other');
    page('one', fn (): string => (string) Entry::find()->id($entry->id)->one()?->title);
    page('two', fn (): string => (string) Entry::find()->id($other->id)->one()?->title);
    $this->get('https://localhost/one')->assertSee('Old title');
    $this->get('https://localhost/two');

    $entry->title = 'New title';
    Elements::saveElement($entry);
    finishRequest();

    expect(saved('https://localhost/one'))->toBeNull()
        ->and(File::exists(pageFile('/one')))->toBeFalse()
        ->and(saved('https://localhost/two'))->not->toBeNull();
    $this->get('https://localhost/one')->assertHeader('X-Peak-Cache', 'saved')->assertSee('New title');
});

it('refreshes the lists when there is a new entry or one is deleted', function () {
    $entry = entry('First');
    listEntries();
    $this->get('https://localhost/news')->assertSee('First');

    Elements::saveElement(entry('Second'));
    finishRequest();
    $this->get('https://localhost/news')->assertHeader('X-Peak-Cache', 'saved')->assertSee('Second');

    Elements::deleteElement($entry);
    finishRequest();
    $this->get('https://localhost/news')->assertHeader('X-Peak-Cache', 'saved')->assertDontSee('First');
});

it('ignores drafts', function () {
    $entry = entry('First');
    listEntries();
    $this->get('https://localhost/news');

    $draft = Drafts::createDraft($entry, 1);
    $draft->title = 'Not yet';
    Elements::saveElement($draft);
    finishRequest();

    $this->get('https://localhost/news')->assertHeader('X-Peak-Cache', 'hit');
});

it('waits for the transaction to end', function () {
    page('about', function (): string {
        CacheDependencyCollector::addTags('my-plugin:nav');

        return 'Hello';
    });
    $this->get('https://localhost/about');

    DB::transaction(function () {
        app(CacheInvalidator::class)->invalidateTags('my-plugin:nav');
        finishRequest();
        expect(saved('https://localhost/about'))->not->toBeNull();
    });

    expect(saved('https://localhost/about'))->toBeNull();
});

it('does not keep a page whose content changed while it was rendering', function () {
    page('about', function (): string {
        CacheDependencyCollector::addTags('my-plugin:nav');
        app(Refresher::class)->refreshTags(['my-plugin:nav']);

        return 'Old';
    });

    $this->get('https://localhost/about')->assertSee('Old')->assertHeader('X-Peak-Cache', 'skip; changed');
    expect(File::exists(pageFile('/about')))->toBeFalse()->and(Page::query()->cached()->count())->toBe(0);
});

it('does not keep a page that was rendering when everything was cleared', function (?Closure $siteId) {
    page('about', function () use ($siteId): string {
        app(Refresher::class)->clear($siteId === null ? null : $siteId());

        return 'Old';
    });

    $this->get('https://localhost/about')->assertHeader('X-Peak-Cache', 'skip; changed');
})->with(['all' => [null], 'its site' => [fn () => primarySiteId()]]);

it('fits a long tag in its column', function () {
    $tag = 'my-plugin:'.str_repeat('x', 300);
    page('about', function () use ($tag): string {
        CacheDependencyCollector::addTags($tag);

        return 'Hello';
    });
    $this->get('https://localhost/about')->assertHeader('X-Peak-Cache', 'saved');

    expect(app(Refresher::class)->refreshTags([$tag]))->toBe(1);
});

it('refreshes a page when its content expires, or when a pending entry goes live', function (array $attributes) {
    $entry = entry('First');
    DB::table('entries')->where('id', $entry->id)->update($attributes);
    listEntries();
    $this->get('https://localhost/news')->assertHeader('X-Peak-Cache', 'saved');
    expect(saved('https://localhost/news')?->dateExpires)->not->toBeNull();

    $this->travel(2)->hours();
    $this->get('https://localhost/news')->assertHeader('X-Peak-Cache', 'saved');

    $this->travelBack();
    Page::query()->update(['dateExpires' => now('UTC')->subMinute()]);
    $this->artisan('peak-cache:refresh-expired')->assertSuccessful();
    expect(saved('https://localhost/news'))->toBeNull();
})->with([
    'expires' => [fn () => ['expiryDate' => now('UTC')->addHour()]],
    'goes live' => [fn () => ['postDate' => now('UTC')->addHour()]],
]);

it('refreshes by address, with wildcards and nothing else', function () {
    page('news/{word}');
    page('news_1');
    collect(['news/a', 'news/b', 'news_1'])->each(fn (string $uri) => $this->get("https://localhost/{$uri}"));

    expect(app(Refresher::class)->refreshUrls(['https://localhost/news/*']))->toBe(2)
        ->and(app(Refresher::class)->refreshUrls(['https://localhost/news%']))->toBe(0)
        ->and(app(Refresher::class)->refreshUrls(['https://localhost/news_1']))->toBe(1);
});

it('removes the page and generates it again', function () {
    withWorker('clearAndGenerate');
    page('about');
    $this->get('https://localhost/about');

    app(Refresher::class)->refreshUrls(['https://localhost/about']);
    expect(File::exists(pageFile('/about')))->toBeFalse();
    Bus::assertDispatched(GeneratePages::class);

    generate();
    expect(File::exists(pageFile('/about')))->toBeTrue()->and(Page::query()->queued()->count())->toBe(0);
});

it('serves the old page until the new one is ready', function () {
    withWorker('keepAndGenerate');
    $text = 'Old';
    page('about', function () use (&$text): string {
        return $text;
    });
    $this->get('https://localhost/about');
    $text = 'New';

    app(Refresher::class)->refreshUrls(['https://localhost/about']);
    app(Refresher::class)->refreshUrls(['https://localhost/about']);
    $this->get('https://localhost/about')->assertHeader('X-Peak-Cache', 'hit')->assertSee('Old');

    generate();
    $this->get('https://localhost/about')->assertHeader('X-Peak-Cache', 'hit')->assertSee('New');
    expect(FakeGenerator::$calls)->toBe([['https://localhost/about']]);
});

it('never keeps an old page when the new one fails', function (GeneratedPage $answer, int $rows) {
    withWorker('keepAndGenerate');
    page('about');
    $this->get('https://localhost/about');
    FakeGenerator::$answer = fn (): GeneratedPage => $answer;

    app(Refresher::class)->refreshUrls(['https://localhost/about']);
    generate();

    expect(File::exists(pageFile('/about')))->toBeFalse()->and(Page::query()->count())->toBe($rows);
})->with([
    'no response' => [new GeneratedPage(null), 1],
    'an error' => [new GeneratedPage(500, 'skip; status'), 1],
    'not cacheable any more' => [new GeneratedPage(200, 'skip; set-cookie'), 1],
    'the old file' => [new GeneratedPage(200, 'hit'), 1],
    'not found' => [new GeneratedPage(404, 'skip; status'), 0],
    'a redirect' => [new GeneratedPage(302), 0],
]);

it('removes the old pages that the queue never refreshed', function () {
    withWorker('keepAndGenerate');
    page('about');
    $this->get('https://localhost/about');
    app(Refresher::class)->refreshUrls(['https://localhost/about']);

    $this->artisan('peak-cache:refresh-expired');
    expect(File::exists(pageFile('/about')))->toBeTrue();

    $this->travel(20)->minutes();
    $this->artisan('peak-cache:refresh-expired');
    expect(File::exists(pageFile('/about')))->toBeFalse();
});

it('never generates inside the request without a worker', function () {
    settings(['refreshMode' => 'keepAndGenerate']);
    page('about');
    $this->get('https://localhost/about');

    app(Refresher::class)->refreshUrls(['https://localhost/about']);

    expect(File::exists(pageFile('/about')))->toBeFalse()->and(Page::query()->queued()->count())->toBe(0);
});

it('limits the pages at once, and only one process generates', function () {
    withWorker('clearAndGenerate');
    settings(['concurrency' => 2]);
    page('any/{word}');
    collect(range(1, 5))->each(fn (int $n) => $this->get("https://localhost/any/{$n}"));
    app(Refresher::class)->refreshAll();

    $lock = app(Generation::class)->lock();
    $lock->get();
    expect(app(Generation::class)->run(10, fn () => null))->toBeFalse();
    $lock->release();

    generate();
    expect(array_map(count(...), FakeGenerator::$calls))->toBe([2, 2, 1]);
});

it('generates the pages of the entries that nobody visited', function () {
    withWorker('clearAndGenerate');
    $entry = entry('First');
    DB::table('elements_sites')->where('elementId', $entry->id)->update(['uri' => 'news/first']);
    settings(['extraUris' => [['site' => '', 'uri' => 'about']]]);
    page('news/{word}');
    page('about');

    app(Refresher::class)->queue();
    generate();

    expect(Page::query()->cached()->orderBy('url')->pluck('url')->all())->toBe(['https://localhost/about', 'https://localhost/news/first']);
});

it('remembers the changes for a day, and always the last one', function () {
    $changes = app(Changes::class);
    $changes->record(['a', 'b']);
    $last = $changes->last();
    $this->travel(2)->days();
    $changes->prune();

    expect($changes->last())->toBe($last)->and(DB::table(Changes::TABLE)->count())->toBe(1);
});
