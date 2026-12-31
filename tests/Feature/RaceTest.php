<?php

use CraftCms\Cms\Entry\Elements\Entry;
use CraftCms\Cms\Support\Facades\Elements;
use Illuminate\Support\Facades\File;
use MauricioDulce\PeakCache\Drivers;
use MauricioDulce\PeakCache\Enums\SkipReason;
use MauricioDulce\PeakCache\Models\Page;
use MauricioDulce\PeakCache\PendingChanges;
use MauricioDulce\PeakCache\Purgers\Purger;
use MauricioDulce\PeakCache\SitePages;
use MauricioDulce\PeakCache\Storage\PageFiles;
use MauricioDulce\PeakCache\Tests\FakeGenerator;

it('always owns its folder while others save and the cache is cleared', function () {
    $files = app(PageFiles::class);
    $seconds = (float) (getenv('PEAK_CACHE_RACE') ?: 1.5);
    $writers = [];

    foreach (range(1, 4) as $writer) {
        $process = pcntl_fork();

        if ($process === 0) {
            for ($end = microtime(true) + $seconds, $number = 0; microtime(true) < $end; $number++) {
                rescue(fn () => $files->write("localhost/{$writer}/".($number % 20), 'x'), report: false);
            }

            // Without the shutdown of the test, which would delete its files.
            posix_kill((int) getmypid(), SIGKILL);
        }

        $writers[] = $process;
    }

    $clears = 0;

    for ($end = microtime(true) + $seconds; microtime(true) < $end; $clears++) {
        rescue(fn () => $files->clear(), report: false);
        usleep(200);
    }

    foreach ($writers as $process) {
        pcntl_waitpid($process, $status);
    }

    expect($clears)->toBeGreaterThan(20)->and(PageFiles::owns($files->root()))->toBeTrue();
    $files->write('localhost/last', 'x');
    $files->clear();
    expect(File::allFiles($files->root()))->toBe([]);
})->skip(! function_exists('pcntl_fork'), 'It needs the pcntl extension.');

it('stops generating a page that changes itself', function (string $mode) {
    withWorker($mode);
    $entry = entry('Counter');
    page('views', function () use ($entry): string {
        $counter = Entry::find()->id($entry->id)->one();
        $counter->title = 'Views '.random_int(1, 1_000_000_000);
        Elements::saveElement($counter);

        return 'Hello';
    });
    $this->get('https://localhost/views');
    app(PendingChanges::class)->flush();
    FakeGenerator::$answer = fn () => count(FakeGenerator::$calls) > 10 ? throw new RuntimeException('It does not stop.') : null;

    generate();

    expect(count(FakeGenerator::$calls))->toBe(3)
        ->and(Page::query()->sole()->skipped)->toBe(SkipReason::Unstable)
        ->and(File::exists(pageFile('/views')))->toBeFalse();
})->with(['clearAndGenerate', 'keepAndGenerate']);

it('tells the proxy about an expired page that a visit replaces or removes', function (bool $isGone) {
    $exists = true;
    page('about', function () use (&$exists): string {
        abort_unless($exists, 404);

        return 'Hello';
    });
    $this->get('https://localhost/about');
    Page::query()->update(['dateExpires' => now('UTC')->subSeconds(20)]);
    $exists = ! $isGone;
    File::put(pageFile('/about'), 'Old');
    $purger = new class implements Purger
    {
        /** @var list<array{list<string>, string|null}> */
        public static array $purged = [];

        public static function label(): string
        {
            return 'Test';
        }

        public function purge(array $urls): void
        {
            self::$purged[] = [$urls, File::exists(pageFile('/about')) ? File::get(pageFile('/about')) : null];
        }

        public function purgeEverything(): void {}

        public function test(): void {}
    };
    $purger::$purged = [];
    app(Drivers::class)->addPurger('test', $purger::class);
    settings(['purger' => 'test']);

    $this->get('https://localhost/about');

    expect($purger::$purged)->toBe([[['https://localhost/about'], $isGone ? null : 'Hello']]);
})->with(['replaces' => false, 'removes' => true]);

it('does not let the proxy keep a page after it expires', function () {
    settings(['purger' => 'cloudflare']);
    $this->freezeSecond();
    page('about');
    $this->get('https://localhost/about');
    Page::query()->update(['dateExpires' => now('UTC')->addMinutes(10)]);

    expect($this->get('https://localhost/about')->headers->getCacheControlDirective('s-maxage'))->toBe('600');
});

it('finds new pages although the list has pages that are gone', function () {
    settings(['maxPages' => 1, 'extraUris' => [['site' => '', 'uri' => 'new']]]);
    page('old');
    $this->get('https://localhost/old');
    Page::query()->update(['dateCached' => null]);

    app(SitePages::class)->discover();
    expect(Page::query()->where('uri', 'new')->exists())->toBeTrue();
});
