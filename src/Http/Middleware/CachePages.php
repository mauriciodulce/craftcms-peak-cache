<?php

namespace MauricioDulce\PeakCache\Http\Middleware;

use Closure;
use CraftCms\Cms\Asset\AssetTransformers;
use CraftCms\Cms\Cache\CacheDependencyCollector;
use CraftCms\Cms\Cms;
use CraftCms\Cms\Http\ResponseHeaders;
use DateTimeInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use MauricioDulce\PeakCache\Cacheability;
use MauricioDulce\PeakCache\CacheStatus;
use MauricioDulce\PeakCache\Changes;
use MauricioDulce\PeakCache\Data\PageUrl;
use MauricioDulce\PeakCache\Enums\SkipReason;
use MauricioDulce\PeakCache\GenerationToken;
use MauricioDulce\PeakCache\PageStore;
use MauricioDulce\PeakCache\Settings;
use MauricioDulce\PeakCache\Storage\PageFiles;
use MauricioDulce\PeakCache\Support\LostHeaders;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Global, so it sees the request before Craft rewrites it and the response with all its cookies. */
readonly class CachePages
{
    public const string HEADER = 'X-Peak-Cache';

    public function __construct(
        private Settings $settings,
        private Cacheability $cacheability,
        private Changes $changes,
        private PageStore $store,
        private PageFiles $files,
    ) {}

    public function handle(Request $request, Closure $next): mixed
    {
        if (! Cms::isInstalled()) {
            return $next($request);
        }

        $page = $this->cacheability->page($request);

        if ($page instanceof SkipReason) {
            return $this->mark($next($request), "skip; {$page->value}");
        }

        $generating = GenerationToken::isValid($request, $page);
        $saved = $generating ? null : $this->saved($request, $page);

        if ($saved !== null) {
            return $saved;
        }

        $reason = match (true) {
            $request->isMethod('HEAD') => SkipReason::Method,
            $page->query !== (string) $request->server->get('QUERY_STRING') => SkipReason::IgnoredParams,
            default => null,
        };

        return $reason === null
            ? $this->render($request, $page, $next, $generating)
            : $this->mark($next($request), "skip; {$reason->value}");
    }

    /** The generated page carries the reason, so the panel can show it. */
    private function render(Request $request, PageUrl $page, Closure $next, bool $generating): mixed
    {
        try {
            $since = $this->changes->last();
        } catch (Throwable $exception) {
            report($exception);

            return $next($request);
        }

        $started = now();
        $this->allowCaching($started);
        $collector = app(CacheDependencyCollector::class);
        // It also asks when an entry of the lists of the page goes live, which Craft skips for a response.
        $dependencies = $collector->start();

        try {
            $response = $generating
                ? app(AssetTransformers::class)->withImmediateTransforms(fn (): mixed => $next($request))
                : $next($request);

            if (! $response instanceof Response) {
                return $response;
            }

            $reason = $this->cacheability->response($page, $response, $dependencies) ?? $this->store->save($page, $response, $dependencies, $since);
        } finally {
            $collector->stop($dependencies);
        }

        return $reason === null ? $this->mark($response, 'saved') : $this->skip($page, $response, $reason, $started);
    }

    private function skip(PageUrl $page, Response $response, SkipReason $reason, DateTimeInterface $started): Response
    {
        if ($reason !== SkipReason::Locked) {
            rescue(fn () => $this->store->forget($page, in_array($response->getStatusCode(), [404, 410], true)));
        }

        // Only the default of this plugin: the page could have its own.
        if ($response->getLastModified()?->getTimestamp() === $started->getTimestamp() && $response->headers->getCacheControlDirective('s-maxage') === (string) $this->settings->proxyLifetime) {
            $response->headers->removeCacheControlDirective('s-maxage');
        }

        $detail = '';

        if ($reason === SkipReason::ResponseHeader) {
            $headers = $this->cacheability->lostHeaders($response);
            LostHeaders::remember($headers);
            $detail = '='.implode(',', $headers);
        }

        Log::debug("Peak Cache did not save {$page->url()}: {$reason->label()} {$detail}");
        $this->mark($response, "skip; {$reason->value}{$detail}");

        return $response;
    }

    private function saved(Request $request, PageUrl $page): ?Response
    {
        try {
            $record = $this->store->find($page);
            $html = $record === null ? null : $this->files->read($record->folder);
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        if ($record === null || $html === null) {
            return null;
        }

        $exact = (string) $request->server->get('QUERY_STRING') === $page->query;

        if ($exact) {
            CacheStatus::phpAnswered();
        }

        $response = new Response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8', self::HEADER => 'hit']);
        $response->setCache($this->cacheOptions($exact, $record->dateExpires))->setEtag(hash('xxh128', $html));
        $response->isNotModified($request);

        // Only the router does this for the other responses.
        return $response->prepare($request);
    }

    /** As defaults, so a page that sets its own headers keeps them. */
    private function allowCaching(DateTimeInterface $started): void
    {
        $options = $this->cacheOptions();
        app(ResponseHeaders::class)->cacheControl(default: true)
            ->setPublic()
            ->setMaxAge($options['max_age'])
            ->setMustRevalidate()
            ->setLastModified($started);

        if (isset($options['s_maxage'])) {
            app(ResponseHeaders::class)->cacheControl(default: true)->setSharedMaxAge($options['s_maxage']);
        }
    }

    /** @return array{public: true, must_revalidate: true, max_age: int, s_maxage?: int} */
    private function cacheOptions(bool $purgeable = true, ?DateTimeInterface $expiry = null): array
    {
        $lifetime = $expiry === null ? $this->settings->proxyLifetime : max(0, min($this->settings->proxyLifetime, $expiry->getTimestamp() - now()->getTimestamp()));

        return [
            'public' => true,
            'must_revalidate' => true,
            'max_age' => $this->settings->browserLifetime,
            // Only when something can remove that same URL from the proxy.
            ...$this->settings->purger === 'none' || ! $purgeable ? [] : ['s_maxage' => $lifetime],
        ];
    }

    private function mark(mixed $response, string $value): mixed
    {
        if ($response instanceof Response) {
            $response->headers->set(self::HEADER, $value);
        }

        return $response;
    }
}
