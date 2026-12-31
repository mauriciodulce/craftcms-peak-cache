# Extending

## Events

In `MauricioDulce\PeakCache\Events`:

| | |
| --- | --- |
| `PageSaving` | Before a page is saved. Change `html`, add `tags`, or set `save` to `false`. |
| `PageSaved` | After. |
| `PagesRefreshing` | Before some pages are removed or queued. |
| `CacheCleared` | After every page, or those of a site, were removed. |

```php
use Illuminate\Support\Facades\Event;
use MauricioDulce\PeakCache\Events\PageSaving;

Event::listen(function (PageSaving $event): void {
    $event->save = ! str_contains($event->html, 'data-private');
});
```

## From PHP

```php
use MauricioDulce\PeakCache\Refresher;

app(Refresher::class)->refreshUrls(['https://example.com/news/*']);
app(Refresher::class)->refreshTags(['weather']);
app(Refresher::class)->refreshAll();
app(Refresher::class)->clear();
```

## Another proxy or generator

Implement `MauricioDulce\PeakCache\Purgers\Purger` or `MauricioDulce\PeakCache\Generators\Generator`, and add it in the `boot()` method of a service provider:

```php
use MauricioDulce\PeakCache\Drivers;

$this->app->afterResolving(Drivers::class, fn (Drivers $drivers) => $drivers->addPurger('mine', MyPurger::class));
```

It then appears in the settings.
