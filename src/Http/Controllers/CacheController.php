<?php

namespace MauricioDulce\PeakCache\Http\Controllers;

use CraftCms\Cms\Http\RespondsWithFlash;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use MauricioDulce\PeakCache\Drivers;
use MauricioDulce\PeakCache\Enums\RefreshMode;
use MauricioDulce\PeakCache\Jobs\GeneratePages;
use MauricioDulce\PeakCache\Models\Page;
use MauricioDulce\PeakCache\Purgers\ProxyPurges;
use MauricioDulce\PeakCache\Refresher;
use MauricioDulce\PeakCache\Settings;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** The buttons of the panel. */
class CacheController
{
    use RespondsWithFlash;

    public function __construct(private readonly Refresher $refresher) {}

    public function refresh(Request $request): Response
    {
        return $this->refreshed($this->refresher->refreshAll($this->siteId($request)));
    }

    public function refreshPage(Request $request): Response
    {
        return $this->refreshed($this->refresher->refreshPage(Page::query()->findOrFail($request->integer('id'))));
    }

    public function refreshExpired(): Response
    {
        return $this->refreshed($this->refresher->refreshExpired());
    }

    public function refreshUrls(Request $request): Response
    {
        return $this->refreshed($this->refresher->refreshUrls($this->lines($request, 'urls', 'Write at least one address.')));
    }

    public function refreshTags(Request $request): Response
    {
        return $this->refreshed($this->refresher->refreshTags($this->lines($request, 'tags', 'Write at least one tag.')));
    }

    public function generate(Request $request, Settings $settings): Response
    {
        if (! $settings->enabled) {
            return $this->asFailure('The cache is turned off.');
        }

        if (! GeneratePages::hasWorker()) {
            return $this->asFailure('The queue has no worker. Run `php artisan peak-cache:generate` instead.');
        }

        return $this->asSuccess("Pages in the queue: {$this->refresher->queue($this->siteId($request))}.");
    }

    public function clear(Request $request): Response
    {
        $this->refresher->clear($this->siteId($request));

        return $this->asSuccess('The saved pages were removed.');
    }

    public function flush(Request $request): Response
    {
        $this->refresher->flush($this->siteId($request));

        return $this->asSuccess('The saved pages and their records were removed.');
    }

    public function purge(Request $request, ProxyPurges $purges): Response
    {
        $purges->everything($this->siteId($request));

        return $this->asSuccess('The proxy was asked to remove the pages.');
    }

    public function testPurger(Drivers $drivers): Response
    {
        try {
            $purger = $drivers->purger();
            $purger?->test();
        } catch (Throwable $exception) {
            return $this->asFailure($exception->getMessage());
        }

        return $purger === null ? $this->asFailure('The settings do not have a proxy.') : $this->asSuccess('The proxy accepted the credentials.');
    }

    private function refreshed(int $count): Response
    {
        $pages = $count === 1 ? '1 page' : "{$count} pages";

        return $this->asSuccess($this->refresher->mode() === RefreshMode::Clear ? "{$pages} removed. Each one is saved again on its next visit." : "{$pages} in the queue.");
    }

    private function siteId(Request $request): ?int
    {
        if (blank($request->input('site'))) {
            return null;
        }

        return (int) (Sites::getSiteById($request->integer('site'), true)->id ?? abort(404));
    }

    /** @return list<string> */
    private function lines(Request $request, string $name, string $message): array
    {
        $lines = Settings::lines($request->string($name)->toString());

        return $lines === [] ? throw ValidationException::withMessages([$name => $message]) : $lines;
    }
}
