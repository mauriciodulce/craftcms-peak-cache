<?php

namespace MauricioDulce\PeakCache;

use Closure;
use CraftCms\Cms\Plugin\PluginSettings;
use CraftCms\Cms\Support\Env;
use Illuminate\Validation\Rule;
use MauricioDulce\PeakCache\Enums\QueryMode;
use MauricioDulce\PeakCache\Enums\RefreshMode;
use MauricioDulce\PeakCache\Storage\PageFiles;
use Override;

class Settings extends PluginSettings
{
    /** At least two levels, so it is never a folder that the site already uses, such as `build`. */
    public const string FOLDER = '#^[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)+$#D';

    public bool $enabled = false;

    public string $refreshMode = RefreshMode::ClearAndGenerate->value;

    /** @var list<array{site?: string, pattern?: string}> */
    public array $included = [] {
        set => self::rows($value, 'pattern');
    }

    /** @var list<array{site?: string, pattern?: string}> */
    public array $excluded = [] {
        set => self::rows($value, 'pattern');
    }

    public string $queryMode = QueryMode::Bypass->value;

    public string $ignoredParams = "utm_*\ngclid\ngbraid\nwbraid\ngad_*\nfbclid\nmsclkid\nttclid\ntwclid\nli_fat_id\nmc_cid\nmc_eid\n_ga\n_gl\nigshid";

    public string $separateParams = '';

    public string $bypassCookies = '';

    /** Under the web root, so the web server can read it. */
    public string $folder = 'cache/peak-cache';

    public bool $gzip = true;

    public bool $brotli = false;

    public bool $timestamp = false;

    /** Hours. Zero keeps a page until its content changes. */
    public int $lifetime = 0;

    public int $maxPages = 10000;

    public string $generator = 'http';

    public int $concurrency = 3;

    public int $generateTimeout = 30;

    /** @var list<array{site?: string, uri?: string}> */
    public array $extraUris = [] {
        set => self::rows($value, 'uri');
    }

    public string $purger = 'none';

    /** Seconds. How long the proxy may keep a page. */
    public int $proxyLifetime = 86400;

    public string $cloudflareZone = '$CLOUDFLARE_ZONE_ID';

    public string $cloudflareToken = '$CLOUDFLARE_API_TOKEN';

    public int $browserLifetime = 0;

    /** Request headers that the proxies of the site add, and that do not change the pages. */
    public string $proxyHeaders = '';

    /** Request headers with which the site answers something else. */
    public string $bypassHeaders = '';

    /** Response headers that a page may lose when it is served from its file. */
    public string $droppedHeaders = '';

    public string $apiKey = '$PEAK_CACHE_API_KEY';

    #[Override]
    public function getRules(): array
    {
        $env = ['nullable', 'string', 'regex:/^\$[A-Z][A-Z0-9_]*$/D'];

        // They end up in the rules of the web server.
        $names = ['nullable', 'string', 'regex:/^[A-Za-z0-9_.*\-\s]*$/D'];

        return [
            'refreshMode' => [Rule::enum(RefreshMode::class)],
            'queryMode' => [Rule::enum(QueryMode::class)],
            'folder' => ['required', 'string', 'max:100', 'regex:'.self::FOLDER, function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && ! PageFiles::isAvailable(public_path($value))) {
                    $fail('This folder already has other files. Choose one for the cache alone.');
                }
            }],
            'ignoredParams' => $names,
            'separateParams' => $names,
            'bypassCookies' => $names,
            'proxyHeaders' => $names,
            'bypassHeaders' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_\-\s]*$/D'],
            'droppedHeaders' => $names,
            'lifetime' => ['integer', 'min:0', 'max:87600'],
            'maxPages' => ['integer', 'min:1', 'max:1000000'],
            'concurrency' => ['integer', 'min:1', 'max:20'],
            'generateTimeout' => ['integer', 'min:1', 'max:40'],
            'proxyLifetime' => ['integer', 'min:0', 'max:31536000'],
            'browserLifetime' => ['integer', 'min:0', 'max:86400'],
            'cloudflareToken' => $env,
            'apiKey' => $env,
        ];
    }

    #[Override]
    public function attributeLabels(): array
    {
        return [
            'folder' => 'cache folder',
            'ignoredParams' => 'list of parameters that do not change the page',
            'separateParams' => 'list of parameters with their own page',
            'bypassCookies' => 'list of cookies',
            'bypassHeaders' => 'list of request headers that ask for something else',
            'proxyHeaders' => 'list of request headers of your proxies',
            'droppedHeaders' => 'list of response headers that can be lost',
            'cloudflareToken' => 'API token',
            'apiKey' => 'API key',
        ];
    }

    public function refreshMode(): RefreshMode
    {
        return RefreshMode::tryFrom($this->refreshMode) ?? RefreshMode::Clear;
    }

    public function queryMode(): QueryMode
    {
        return QueryMode::tryFrom($this->queryMode) ?? QueryMode::Bypass;
    }

    /**
     * The panel sends the rows with their own keys.
     *
     * @param  array<array-key, mixed>  $rows
     * @return list<array<string, string>>
     */
    private static function rows(array $rows, string $name): array
    {
        return array_values(array_map(
            fn (array $row): array => ['site' => (string) ($row['site'] ?? ''), $name => trim((string) ($row[$name] ?? ''), "/ \n\r\t")],
            array_filter($rows, is_array(...)),
        ));
    }

    /** @return list<string> */
    public static function lines(string $text): array
    {
        return array_values(array_filter(array_map(trim(...), preg_split('/\R/', $text) ?: []), filled(...)));
    }

    /** Only an environment variable: the value itself would end up in the project config. */
    public static function secret(string $name): ?string
    {
        $value = str_starts_with($name, '$') ? Env::parse($name) : null;

        return filled($value) && $value !== $name ? $value : null;
    }
}
