<?php

use CraftCms\Cms\Cms;
use Illuminate\Support\Facades\File;
use MauricioDulce\PeakCache\Models\Page;

it('only accepts what can be a file of a site', function (string $url) {
    expect(resolvePage($url))->toBeNull();
})->with([
    'another host' => 'https://evil.example/about',
    'another scheme' => 'http://localhost/about',
    'another port' => 'https://localhost:8443/about',
    'a parent folder' => 'https://localhost/../about',
    'an encoded parent folder' => 'https://localhost/%2e%2e/about',
    'an encoded slash' => 'https://localhost/a%2Fb',
    'an encoded backslash' => 'https://localhost/a%5Cb',
    'a null byte' => 'https://localhost/a%00',
    'a new line' => 'https://localhost/a%0Ab',
    'an encoded percent sign' => 'https://localhost/%252e%252e',
    'two slashes' => 'https://localhost//about',
    'a hidden file' => 'https://localhost/.env',
    'a script' => 'https://localhost/shell.php',
    'a script inside' => 'https://localhost/a.phtml/b',
    'the file name of the pages' => 'https://localhost/about/index.html',
    'its compressed copy' => 'https://localhost/index.html.gz',
    'the folder of the parameters' => 'https://localhost/__q/a=1',
    'not UTF-8' => 'https://localhost/%C3%28',
    'a long name' => 'https://localhost/'.str_repeat('a', 201),
    'a long path' => 'https://localhost/'.str_repeat('aaaaaaaaa/', 90).'a',
    'the last slash' => 'https://localhost/about/',
    'a wildcard' => 'https://localhost/a*',
]);

it('turns an address into one folder', function (string $url, string $folder) {
    expect(resolvePage($url)?->folder())->toBe($folder);
})->with([
    ['https://localhost', 'localhost'],
    ['https://localhost/', 'localhost'],
    ['https://LOCALHOST:443/about', 'localhost/about'],
    ['https://localhost/caf%C3%A9/a%20b', 'localhost/café/a b'],
    ['https://localhost/about?utm_source=x&gclid=1', 'localhost/about'],
]);

it('uses the last slash when Craft does', function () {
    Cms::config()->routing->addTrailingSlashesToUrls = true;

    expect(resolvePage('https://localhost/about/')?->folder())->toBe('localhost/about')
        ->and(resolvePage('https://localhost/about'))->toBeNull();
});

it('does not save an address with ignored parameters, but serves it', function () {
    page('about', fn (): string => e(request()->fullUrl()));

    $this->get('https://localhost/about?utm_source=evil')->assertHeader('X-Peak-Cache', 'skip; ignored-params');
    expect(Page::query()->count())->toBe(0);

    $this->get('https://localhost/about')->assertHeader('X-Peak-Cache', 'saved');
    $this->get('https://localhost/about?utm_source=evil&fbclid=2')->assertHeader('X-Peak-Cache', 'hit')->assertDontSee('evil');
});

it('leaves out the other parameters', function () {
    page('about');

    $this->get('https://localhost/about?q=1')->assertHeader('X-Peak-Cache', 'skip; query');
    $this->get('https://localhost/about?utm_source=a&q=1')->assertHeader('X-Peak-Cache', 'skip; query');
});

it('saves a page for each allowed parameter', function () {
    settings(['queryMode' => 'separate', 'separateParams' => "category\nsort"]);
    page('about', fn (): string => 'Category '.e(request('category')));

    $this->get('https://localhost/about?category=2')->assertHeader('X-Peak-Cache', 'saved')->assertSee('Category 2');
    $this->get('https://localhost/about?category=2')->assertHeader('X-Peak-Cache', 'hit')->assertSee('Category 2');
    expect(File::get(pageFile('/about/__q/category=2')))->toBe('Category 2');

    foreach (['category=2&other=1', 'sort=a&category=2', 'category=2&category=3', 'category=%2e%2e', 'category=2&utm_source=a', 'category[]=1'] as $query) {
        $this->get("https://localhost/about?{$query}")->assertHeader('X-Peak-Cache', 'skip; query');
    }
});

it('serves one page for any parameter when the settings say so', function () {
    settings(['queryMode' => 'ignore']);
    page('about');
    $this->get('https://localhost/about');

    $this->get('https://localhost/about?anything=1')->assertHeader('X-Peak-Cache', 'hit');
});

it('follows the included and excluded pages', function () {
    settings(['included' => [['site' => '', 'pattern' => 'news*']], 'excluded' => [['site' => '', 'pattern' => 'news/private/*']]]);
    page('news/{any?}');
    page('news/private/{any}');
    page('about');

    $this->get('https://localhost/news/one')->assertHeader('X-Peak-Cache', 'saved');
    $this->get('https://localhost/news/private/one')->assertHeader('X-Peak-Cache', 'skip; pattern');
    $this->get('https://localhost/about')->assertHeader('X-Peak-Cache', 'skip; pattern');
});

it('stops at the maximum number of pages', function () {
    settings(['maxPages' => 2]);
    page('any/{word}');

    $this->get('https://localhost/any/1')->assertHeader('X-Peak-Cache', 'saved');
    $this->get('https://localhost/any/2')->assertHeader('X-Peak-Cache', 'saved');
    $this->get('https://localhost/any/3')->assertHeader('X-Peak-Cache', 'skip; limit');
});
