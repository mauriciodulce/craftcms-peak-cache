<?php

namespace MauricioDulce\PeakCache\ServerRules;

use CraftCms\Cms\Cms;
use MauricioDulce\PeakCache\Cacheability;
use MauricioDulce\PeakCache\Data\PageUrl;
use MauricioDulce\PeakCache\Enums\QueryMode;
use MauricioDulce\PeakCache\GenerationToken;
use MauricioDulce\PeakCache\PageUrls;
use MauricioDulce\PeakCache\Settings;
use MauricioDulce\PeakCache\Support\PlainRequest;
use MauricioDulce\PeakCache\Support\QueryString;

/** The same decisions as `Cacheability`, as regular expressions that the three servers understand. */
readonly class RuleValues
{
    public function __construct(
        private Settings $settings,
        private Cacheability $cacheability,
        private PageUrls $urls,
    ) {}

    public function folder(): string
    {
        return '/'.$this->settings->folder;
    }

    public function hosts(): string
    {
        return $this->alternatives($this->urls->hosts());
    }

    public function cookies(): string
    {
        return '(^|;[ ]*)('.$this->alternatives($this->cacheability->privateCookies(), '[^=;]*').')=';
    }

    /** @return list<string> */
    public function headers(): array
    {
        return array_values(array_unique([...PlainRequest::PARTIAL_HEADERS, ...Settings::lines($this->settings->bypassHeaders), GenerationToken::HEADER]));
    }

    /** Scripts and frames can get another answer than a person who opens the page. */
    public function destination(): string
    {
        return '^(document)?$';
    }

    public function json(): string
    {
        return '^application/([a-z0-9.-]+[+])?json';
    }

    /** The query strings that get the page without parameters. */
    public function ignoredQuery(): string
    {
        $ignored = Settings::lines($this->settings->ignoredParams);

        // A proxy would keep a copy for each of these URLs, and nothing would remove them. PHP answers them.
        if ($this->settings->purger !== 'none') {
            return '^$';
        }

        if ($this->settings->queryMode() === QueryMode::Ignore) {
            return '^('.QueryString::SAFE_NAME.'(=[^&]*)?(&|$))*$';
        }

        return $ignored === [] ? '^$' : '^(('.$this->alternatives($ignored, '[A-Za-z0-9_~-]*').')(=[^&]*)?(&|$))*$';
    }

    public function reservedQuery(): string
    {
        return '(^|&)('.$this->alternatives(QueryString::reserved()).')(=|&|$)';
    }

    /** Null when no page has its own parameters. */
    public function savedQuery(): ?string
    {
        return $this->settings->queryMode() === QueryMode::Separate ? '^'.QueryString::SAFE.'$' : null;
    }

    public function queryFolder(): string
    {
        return '/'.PageUrl::QUERY_FOLDER.'/';
    }

    /** The paths in the form that the site does not use, with or without the last slash. */
    public function otherPaths(): string
    {
        return Cms::config()->routing->addTrailingSlashesToUrls ? '[^/]$' : '.+/$';
    }

    /** The home pages of the sites in a folder, which have both forms. */
    public function homePaths(): ?string
    {
        $bases = $this->urls->basePaths();

        return $bases === [] ? null : '^('.$this->alternatives($bases).')/?$';
    }

    public function cacheControl(): string
    {
        $proxy = $this->settings->purger === 'none' ? '' : ", s-maxage={$this->settings->proxyLifetime}";

        return "public, max-age={$this->settings->browserLifetime}, must-revalidate{$proxy}";
    }

    public function hasBrotli(): bool
    {
        return $this->settings->brotli;
    }

    public function hasGzip(): bool
    {
        return $this->settings->gzip;
    }

    /** @param list<string> $patterns */
    private function alternatives(array $patterns, string $wildcard = '.*'): string
    {
        return implode('|', array_map(
            fn (string $pattern): string => str_replace('\*', $wildcard, preg_quote($pattern)),
            $patterns,
        ));
    }
}
