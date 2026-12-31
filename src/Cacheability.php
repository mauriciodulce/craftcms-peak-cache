<?php

namespace MauricioDulce\PeakCache;

use CraftCms\Cms\Cache\CacheDependencies;
use CraftCms\Cms\Http\ResponseCacheability;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use MauricioDulce\PeakCache\Data\PageUrl;
use MauricioDulce\PeakCache\Enums\SkipReason;
use MauricioDulce\PeakCache\Support\LostHeaders;
use MauricioDulce\PeakCache\Support\Patterns;
use MauricioDulce\PeakCache\Support\PlainRequest;
use Symfony\Component\HttpFoundation\Response;

readonly class Cacheability
{
    public function __construct(private Settings $settings, private PageUrls $urls) {}

    public function page(Request $request): PageUrl|SkipReason
    {
        return match (true) {
            ! $this->settings->enabled, app()->isDownForMaintenance() => SkipReason::Disabled,
            ! in_array($request->getRealMethod(), ['GET', 'HEAD'], true) => SkipReason::Method,
            ! PlainRequest::check($request, Settings::lines($this->settings->proxyHeaders)) => SkipReason::Header,
            array_any(Settings::lines($this->settings->bypassHeaders), $request->headers->has(...)) => SkipReason::Header,
            $this->hasPrivateCookie($request) => SkipReason::Cookie,
            default => $this->address($request),
        };
    }

    /** @param CacheDependencies $dependencies What the whole request used, also outside Craft's routes. */
    public function response(PageUrl $page, Response $response, CacheDependencies $dependencies): ?SkipReason
    {
        $expiry = $dependencies->getExpiryDate();

        return match (true) {
            Vite::isRunningHot() => SkipReason::DevServer,
            $response->getStatusCode() !== 200 => SkipReason::Status,
            ! $this->isHtml($response) => SkipReason::ContentType,
            $response->headers->getCookies() !== [] => SkipReason::SetCookie,
            $this->lostHeaders($response) !== [] => SkipReason::ResponseHeader,
            // Craft also expires a page now when one of its images is not ready.
            ! app(ResponseCacheability::class)->isCacheable($response) => SkipReason::Uncacheable,
            $expiry !== null && $expiry->getTimestamp() <= now()->getTimestamp() => SkipReason::Expired,
            Sites::getCurrentSite()->id !== $page->site->id => SkipReason::OtherSite,
            default => null,
        };
    }

    /** @return list<string> */
    public function lostHeaders(Response $response): array
    {
        return LostHeaders::of($response, Settings::lines($this->settings->droppedHeaders));
    }

    /** @return list<string> Patterns of the cookies that a visitor with something of their own has. */
    public function privateCookies(): array
    {
        return array_values(array_unique([
            (string) config('session.cookie'),
            'remember_*',
            ...Settings::lines($this->settings->bypassCookies),
        ]));
    }

    private function hasPrivateCookie(Request $request): bool
    {
        $patterns = $this->privateCookies();

        return array_any(array_map(strval(...), $request->cookies->keys()), fn (string $name): bool => Str::is($patterns, $name));
    }

    private function address(Request $request): PageUrl|SkipReason
    {
        if ($request->isCpRequest() || $request->isActionRequest()) {
            return SkipReason::Panel;
        }

        $page = $this->urls->fromRequest($request);

        if ($page === null) {
            return blank($request->server->get('QUERY_STRING')) ? SkipReason::Address : SkipReason::Query;
        }

        return Patterns::allow($page, $this->settings) ? $page : SkipReason::Pattern;
    }

    private function isHtml(Response $response): bool
    {
        $content = $response->getContent();

        return is_string($content)
            && trim($content) !== ''
            && preg_match('#^text/html(;\s*charset="?utf-8"?)?$#iD', trim((string) $response->headers->get('Content-Type', 'text/html'))) === 1;
    }
}
