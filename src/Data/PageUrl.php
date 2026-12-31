<?php

namespace MauricioDulce\PeakCache\Data;

use CraftCms\Cms\Site\Data\Site;

final readonly class PageUrl
{
    public const string QUERY_FOLDER = '__q';

    /**
     * @param  string  $root  The scheme, host and port of the site.
     * @param  string  $path  Decoded, with its leading slash.
     */
    public function __construct(
        public Site $site,
        public string $root,
        public string $host,
        public string $path,
        public string $query = '',
    ) {}

    public function url(): string
    {
        return $this->root.implode('/', array_map(rawurlencode(...), explode('/', $this->path))).($this->query === '' ? '' : "?{$this->query}");
    }

    public function hash(): string
    {
        return self::hashOf($this->url());
    }

    public static function hashOf(string $url): string
    {
        return hash('xxh128', $url);
    }

    /** The folder of the page, inside the cache folder. */
    public function folder(): string
    {
        $folder = $this->host.rtrim($this->path, '/');

        return $this->query === '' ? $folder : $folder.'/'.self::QUERY_FOLDER.'/'.$this->query;
    }

    /** As the panel and the patterns write it: without slashes around it. */
    public function uri(): string
    {
        $base = rtrim(rawurldecode((string) parse_url((string) $this->site->getBaseUrl(), PHP_URL_PATH)), '/');

        return trim(substr($this->path, strlen($base)), '/');
    }
}
