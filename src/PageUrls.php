<?php

namespace MauricioDulce\PeakCache;

use CraftCms\Cms\Cms;
use CraftCms\Cms\Site\Data\Site;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use MauricioDulce\PeakCache\Data\PageUrl;
use MauricioDulce\PeakCache\Support\QueryString;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;

/** Only gives an address to what can be a file of one of the sites. */
readonly class PageUrls
{
    private const int MAX_PATH = 800;

    private const int MAX_SEGMENT = 200;

    public function __construct(private Settings $settings) {}

    public function fromRequest(Request $request): ?PageUrl
    {
        try {
            // A front controller in the address, or a proxy prefix, changes the links of the page.
            if ($request->getBaseUrl() !== '') {
                return null;
            }

            $root = $request->getSchemeAndHttpHost();
        } catch (SuspiciousOperationException) {
            return null;
        }

        return $this->resolve($root, (string) $request->server->get('REQUEST_URI'));
    }

    public function fromUrl(string $url): ?PageUrl
    {
        return preg_match('#^(https?://[^/?\#]+)([^\#]*)#i', $url, $parts) === 1
            ? $this->resolve($parts[1], $parts[2] === '' ? '/' : $parts[2])
            : null;
    }

    public function fromUri(Site $site, string $uri): ?PageUrl
    {
        $base = $site->getBaseUrl();

        if (blank($base)) {
            return null;
        }

        [$path, $query] = array_pad(explode('?', trim($uri, '/'), 2), 2, '');
        $segments = array_map(fn (string $segment): string => rawurlencode(rawurldecode($segment)), array_filter(explode('/', $path), filled(...)));
        $slash = $segments !== [] && Cms::config()->routing->addTrailingSlashesToUrls ? '/' : '';

        return $this->fromUrl(rtrim($base, '/').'/'.implode('/', $segments).$slash.($query === '' ? '' : "?{$query}"));
    }

    /** @return list<string> The host names of the sites that can be cached. */
    public function hosts(): array
    {
        return array_values(array_unique(array_map(fn (Site $site): string => $this->root($site)['host'] ?? '', $this->sites())));
    }

    /** @return list<Site> */
    public function sites(): array
    {
        $sites = Sites::getAllSites(false)->filter(fn (Site $site): bool => $site->hasUrls && $this->root($site) !== null);
        $roots = $sites->mapToGroups(fn (Site $site): array => [$this->root($site)['host'] => $this->root($site)['url']]);

        // The folder only has the host name, so two ports of one host would share their files.
        return array_values($sites->filter(fn (Site $site): bool => $roots[$this->root($site)['host']]->unique()->count() === 1)->all());
    }

    /** @return list<string> The folders of the sites that are not at the root of their host. */
    public function basePaths(): array
    {
        return array_values(array_unique(array_filter(array_map(fn (Site $site): string => $this->root($site)['path'] ?? '', $this->sites()))));
    }

    private function resolve(string $root, string $target): ?PageUrl
    {
        [$rawPath, $rawQuery] = array_pad(explode('?', $target, 2), 2, '');
        $path = $this->path($rawPath);
        $query = new QueryString($rawQuery, $this->settings)->normalized();

        if ($path === null || $query === null) {
            return null;
        }

        $root = $this->normalizeRoot($root);
        $matches = array_filter($this->sites(), function (Site $site) use ($root, $path): bool {
            $base = $this->root($site);

            return $base !== null && $base['url'] === $root && ($base['path'] === '' || str_starts_with("{$path}/", "{$base['path']}/"));
        });
        usort($matches, fn (Site $a, Site $b): int => strlen($this->root($b)['path'] ?? '') <=> strlen($this->root($a)['path'] ?? ''));
        $site = $matches[0] ?? null;

        return $site === null ? null : new PageUrl($site, $root, (string) parse_url($root, PHP_URL_HOST), $path, $query);
    }

    private function path(string $raw): ?string
    {
        if (! str_starts_with($raw, '/') || strlen($raw) > self::MAX_PATH * 3 || preg_match('/%(2f|5c|00)/i', $raw) === 1) {
            return null;
        }

        $path = rawurldecode($raw);

        if (strlen($path) > self::MAX_PATH || ! mb_check_encoding($path, 'UTF-8') || preg_match('#[\x00-\x1F\x7F\\\\<>:"|?*%]|//#', $path) === 1) {
            return null;
        }

        if ($path === '/') {
            return $path;
        }

        $slash = Cms::config()->routing->addTrailingSlashesToUrls ? '/' : '';

        // Craft links to the home page of a site in a folder with its slash, whatever the setting says.
        if (in_array(rtrim($path, '/'), $this->basePaths(), true)) {
            $path = rtrim($path, '/').$slash;
        }

        // Only one of the two forms, so a page does not have two addresses.
        if (str_ends_with($path, '/') !== ($slash === '/')) {
            return null;
        }

        return array_all(explode('/', trim($path, '/')), $this->isSafeSegment(...)) ? $path : null;
    }

    private function isSafeSegment(string $segment): bool
    {
        return strlen($segment) <= self::MAX_SEGMENT
            && ! str_starts_with($segment, '.')
            && $segment !== PageUrl::QUERY_FOLDER
            && ! Str::is('index.html*', $segment, true)
            && preg_match('/\.(ph(p\d*|tml|ar|ps|t)|cgi|pl|py|asp|aspx|jsp|shtml)$/i', $segment) !== 1;
    }

    /** @return array{url: string, host: string, path: string}|null */
    private function root(Site $site): ?array
    {
        $parts = parse_url((string) $site->getBaseUrl());

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host']) || preg_match('/^[a-z0-9.-]+$/iD', $parts['host']) !== 1) {
            return null;
        }

        $url = $this->normalizeRoot("{$parts['scheme']}://{$parts['host']}".(isset($parts['port']) ? ":{$parts['port']}" : ''));

        return ['url' => $url, 'host' => strtolower($parts['host']), 'path' => rtrim(rawurldecode($parts['path'] ?? ''), '/')];
    }

    private function normalizeRoot(string $root): string
    {
        return (string) preg_replace(['#^(http://[^:]+):80$#', '#^(https://[^:]+):443$#'], '$1', strtolower($root));
    }
}
