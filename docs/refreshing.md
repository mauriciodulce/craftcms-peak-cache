# Refreshing

While a page renders, Craft collects a tag for everything it uses: each entry, each asset, each section that it lists. The plugin saves those tags with the page. When Craft announces that a tag changed, the pages with that tag are refreshed, and no others. Drafts and revisions do not refresh anything.

A change in the project config (fields, sections, sites, the settings of any plugin) refreshes everything, and never keeps old pages.

## Modes

| When content changes | |
| --- | --- |
| Remove | The page is removed. Its next visitor waits for it, and saves it. |
| Remove and generate | The page is removed, and the queue saves it again. Nobody sees old content. This is the default. |
| Keep until ready | Visitors get the old page until the queue has the new one. Nobody waits, but for some seconds they see old content. |

If a new page fails, the old one is removed: it is never kept. If the queue does nothing for 15 minutes, the scheduler removes the old pages. With a `sync` queue the mode is always “Remove”.

Several changes before the queue gets to a page only generate it once. One process generates at a time, with the number of pages at once of the settings.

## Pages that refresh too often

Look at the tags of a page in **Cache → Pages**.

- A page with the tag “any entry” has a query that does not say its section, so every entry refreshes it. Give a section to all the entry queries, also to `$entry->getChildren()`, which otherwise becomes a query for any entry. The panel says how many pages have it.
- What is in the header or the footer is on every page. If the footer lists a section, a change in that section refreshes the whole site.

## Other data

Craft does not know about data from an API or from your own tables. Add a tag, and announce when it changes:

```php
use CraftCms\Cms\Cache\CacheInvalidator;
use CraftCms\Cms\Support\Facades\CacheDependencyCollector;

CacheDependencyCollector::addTags('weather');           // While the page renders.
app(CacheInvalidator::class)->invalidateTags('weather'); // When it changes.
```

Or give the pages a number of hours in the settings.

A page that saves an element while it renders, such as a counter of visits, changes itself. After three tries it is left out, with the reason “Its content changed every time that it was generated”.
