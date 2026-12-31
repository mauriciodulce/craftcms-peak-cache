<?php

use CraftCms\Cms\ProjectConfig\ProjectConfig;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Sleep;
use MauricioDulce\PeakCache\Data\GeneratedPage;
use MauricioDulce\PeakCache\Events\PageSaving;
use MauricioDulce\PeakCache\Models\Page;
use MauricioDulce\PeakCache\PendingChanges;
use MauricioDulce\PeakCache\Refresher;
use MauricioDulce\PeakCache\Settings;
use MauricioDulce\PeakCache\Storage\PageFiles;
use MauricioDulce\PeakCache\Tests\FakeGenerator;

/** Files that also do something else the first time that they are written or cleared. */
function filesWith(?Closure $onWrite = null, ?Closure $onClear = null): void
{
    $done = false;
    $once = function (?Closure $callback) use (&$done): void {
        if ($callback !== null && ! $done) {
            $done = true;
            $callback();
        }
    };

    app()->bind(PageFiles::class, fn () => new class(app(Settings::class), fn () => $once($onWrite), fn () => $once($onClear)) extends PageFiles
    {
        public function __construct(Settings $settings, private readonly Closure $onWrite, private readonly Closure $onClear)
        {
            parent::__construct($settings);
        }

        public function write(string $folder, string $html): void
        {
            parent::write($folder, $html);
            ($this->onWrite)();
        }

        public function clear(?string $folder = null): bool
        {
            $isOurs = parent::clear($folder);
            ($this->onClear)();

            return $isOurs;
        }
    });
}

function refreshAbout(): void
{
    app(Refresher::class)->refreshUrls(['https://localhost/about']);
}

it('never writes a page that changed before it was saved', function () {
    page('about');
    $written = false;
    filesWith(onWrite: function () use (&$written) {
        $written = true;
    });
    Page::query()->create(['siteId' => primarySiteId(), 'hash' => resolvePage('https://localhost/about')->hash(), 'url' => 'https://localhost/about', 'uri' => 'about', 'query' => '', 'folder' => 'localhost/about']);
    Event::listen(PageSaving::class, fn () => refreshAbout());

    $this->get('https://localhost/about')->assertHeader('X-Peak-Cache', 'skip; changed');
    expect($written)->toBeFalse();
});

it('removes a page that changed while it was being written', function () {
    page('about');
    filesWith(onWrite: refreshAbout(...));

    $this->get('https://localhost/about')->assertHeader('X-Peak-Cache', 'skip; changed');
    expect(File::exists(pageFile('/about')))->toBeFalse()->and(saved('https://localhost/about'))->toBeNull();
});

it('keeps the row of a page that is saved while everything is cleared', function () {
    page('about');
    $this->get('https://localhost/about');
    filesWith(onClear: fn () => test()->get('https://localhost/about'));

    app(Refresher::class)->clear();

    expect(File::exists(pageFile('/about')))->toBeTrue()->and(saved('https://localhost/about'))->not->toBeNull();
});

it('tries again with a file that could not be deleted, without keeping the others', function () {
    Exceptions::fake();
    page('any/{word}');
    collect([1, 2, 3])->each(fn (int $n) => $this->get("https://localhost/any/{$n}"));
    chmod(dirname(pageFile('/any/1')), 0555);

    try {
        app(Refresher::class)->refreshUrls(['https://localhost/any/*']);
        expect(File::exists(pageFile('/any/1')))->toBeTrue()
            ->and(File::exists(pageFile('/any/2')))->toBeFalse()
            ->and(File::exists(pageFile('/any/3')))->toBeFalse();
        Exceptions::assertReportedCount(1);
        $this->get('https://localhost/any/1');
    } finally {
        chmod(dirname(pageFile('/any/1')), 0775);
    }

    $this->artisan('peak-cache:refresh-expired')->assertSuccessful();
    expect(File::exists(pageFile('/any/1')))->toBeFalse()->and(Page::query()->cached()->count())->toBe(0);
})->skip(fn (): bool => posix_getuid() === 0, 'The root user can delete anything.');

it('tries again at the next minute, also when old pages are kept', function () {
    Exceptions::fake();
    withWorker('keepAndGenerate');
    page('about');
    $this->get('https://localhost/about');
    chmod(dirname(pageFile('/about')), 0555);
    app(Refresher::class)->clear(primarySiteId());
    chmod(dirname(pageFile('/about')), 0775);
    expect(File::exists(pageFile('/about')))->toBeTrue();

    $this->artisan('peak-cache:refresh-expired')->assertSuccessful();
    expect(File::exists(pageFile('/about')))->toBeFalse();
})->skip(fn (): bool => posix_getuid() === 0, 'The root user can delete anything.');

it('removes an old page when the scheduler asks for it again and again without a worker', function () {
    withWorker('keepAndGenerate');
    page('about');
    $this->get('https://localhost/about');
    Page::query()->update(['dateExpires' => now('UTC')->subMinute()]);

    foreach (range(1, 20) as $minute) {
        $this->artisan('peak-cache:refresh-expired');
        $this->travel(1)->minutes();
    }

    expect(File::exists(pageFile('/about')))->toBeFalse();
});

it('puts the pages in the queue again when the generator stops', function () {
    withWorker('keepAndGenerate');
    page('about');
    $this->get('https://localhost/about');
    refreshAbout();
    $queued = Page::query()->sole()->dateQueued;
    FakeGenerator::$answer = fn () => throw new RuntimeException('Stopped');

    expect(generate(...))->toThrow(RuntimeException::class, 'Stopped');
    expect(Page::query()->sole()->dateQueued?->getTimestamp())->toBe($queued?->getTimestamp());
});

it('continues with the pages of a process that was killed', function () {
    withWorker('keepAndGenerate');
    page('about');
    $this->get('https://localhost/about');
    Page::query()->update(['dateQueued' => null, 'dateClaimed' => now('UTC')->subMinutes(20)]);

    generate();
    expect(FakeGenerator::$calls)->toBe([['https://localhost/about']])->and(Page::query()->sole()->dateClaimed)->toBeNull();

    Page::query()->update(['dateQueued' => null, 'dateClaimed' => now('UTC')->subMinutes(20)]);
    $this->travel(20)->minutes();
    $this->artisan('peak-cache:refresh-expired');
    expect(File::exists(pageFile('/about')))->toBeFalse();
});

it('tries again with a page that somebody else is saving', function (string $reason) {
    Sleep::fake();
    withWorker('clearAndGenerate');
    page('about');
    $this->get('https://localhost/about');
    refreshAbout();
    $answers = [new GeneratedPage(200, "skip; {$reason}")];
    FakeGenerator::$answer = function () use (&$answers): ?GeneratedPage {
        return array_shift($answers);
    };

    generate();

    Sleep::assertSleptTimes(1);
    expect(saved('https://localhost/about'))->not->toBeNull()->and(count(FakeGenerator::$calls))->toBe(2);
})->with(['locked', 'changed']);

it('never keeps an old page after a change in the configuration', function (string $path, mixed $value) {
    withWorker('keepAndGenerate');
    page('about');
    $this->get('https://localhost/about');

    app(ProjectConfig::class)->set($path, $value);
    app(PendingChanges::class)->flush();

    expect(File::exists(pageFile('/about')))->toBeFalse()->and(Page::query()->queued()->count())->toBeGreaterThan(0);
})->with([
    'offline' => ['system.live', false],
    'another plugin' => ['plugins.some-seo.settings.titleSuffix', 'New'],
]);

it('never touches a folder that it did not make', function () {
    File::ensureDirectoryExists(public_path('build/assets'));
    File::put(public_path('build/assets/app.js'), 'x');
    settings(['folder' => 'build/assets']);
    page('about');

    $this->get('https://localhost/about')->assertOk();
    app(Refresher::class)->clear();
    app(PageFiles::class)->clear('build/assets');

    expect(File::allFiles(public_path('build')))->toHaveCount(1)->and(saved('https://localhost/about'))->toBeNull();
    $settings = new Settings;
    $settings->setAttributes(['folder' => 'build/assets']);
    expect($settings->validate())->toBeFalse();
});

it('deletes what a stopped process left aside, and keeps its mark', function () {
    page('about');
    $this->get('https://localhost/about');
    File::ensureDirectoryExists(public_path('cache/peak-cache/.old-0123456789ab/localhost'));

    app(Refresher::class)->clear();

    expect(array_values(array_diff(scandir(public_path('cache/peak-cache')) ?: [], ['.', '..'])))->toBe([PageFiles::MARK]);
});

it('saves again after somebody deletes the folder by hand', function () {
    page('any/{word}');
    $this->get('https://localhost/any/1');
    File::deleteDirectory(public_path('cache'));

    $this->get('https://localhost/any/2')->assertHeader('X-Peak-Cache', 'saved');
    app(Refresher::class)->clear();
    expect(File::exists(pageFile('/any/2')))->toBeFalse();
});

it('does not forget a page that it could not delete because the mark is gone', function () {
    Exceptions::fake();
    page('about');
    $this->get('https://localhost/about');
    unlink(public_path('cache/peak-cache/'.PageFiles::MARK));

    app(Refresher::class)->clear();
    refreshAbout();

    Exceptions::assertReportedCount(2);
    expect(File::exists(pageFile('/about')))->toBeTrue()->and(saved('https://localhost/about'))->not->toBeNull();
});

it('does not count the pages that wait for a visit', function () {
    settings(['maxPages' => 1]);
    page('any/{word}');
    $this->get('https://localhost/any/1')->assertHeader('X-Peak-Cache', 'saved');
    app(Refresher::class)->clear();

    $this->get('https://localhost/any/2')->assertHeader('X-Peak-Cache', 'saved');
    $this->get('https://localhost/any/1')->assertHeader('X-Peak-Cache', 'skip; limit');
});

it('does not count the pages that are gone', function () {
    settings(['maxPages' => 1]);
    $exists = true;
    page('old', function () use (&$exists): string {
        abort_unless($exists, 404);

        return 'Hello';
    });
    page('new');
    $this->get('https://localhost/old')->assertHeader('X-Peak-Cache', 'saved');
    $exists = false;
    app(Refresher::class)->refreshUrls(['https://localhost/old']);
    $this->get('https://localhost/old');

    $this->get('https://localhost/new')->assertHeader('X-Peak-Cache', 'saved');
    expect(Page::query()->count())->toBe(1);
});
