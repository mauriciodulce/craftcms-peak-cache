<?php

namespace MauricioDulce\PeakCache\Support;

use CraftCms\Cms\Cms;
use Illuminate\Support\Str;
use MauricioDulce\PeakCache\Enums\QueryMode;
use MauricioDulce\PeakCache\Settings;

/** Reads a raw query string by the same rules that the web servers get. */
final readonly class QueryString
{
    /** Without encoded characters, so PHP and the web servers read the same file name. */
    public const string SAFE = '[A-Za-z0-9_=&.,~-]{1,200}';

    public const string SAFE_NAME = '[A-Za-z0-9_~-]+';

    /** @var list<string> */
    private array $names;

    public function __construct(public string $raw, private Settings $settings)
    {
        $this->names = array_map(
            fn (string $pair): string => explode('=', $pair, 2)[0],
            array_values(array_filter(explode('&', $raw), fn (string $pair): bool => $pair !== '')),
        );
    }

    /**
     * They choose what Craft answers, so they are never ignored.
     *
     * @return list<string>
     */
    public static function reserved(): array
    {
        $routing = Cms::config()->routing;
        $page = trim($routing->pageTrigger, '?/=');

        return array_values(array_unique(array_filter([
            $routing->tokenParam,
            $routing->siteToken,
            'action',
            'x-craft-preview',
            'x-craft-live-preview',
            $page,
        ])));
    }

    /** The query string of the page that answers this one, or null when it is not cached. */
    public function normalized(): ?string
    {
        $names = array_filter($this->names, fn (string $name): bool => ! $this->isIgnored($name));

        if ($names === []) {
            return '';
        }

        if ($this->settings->queryMode() !== QueryMode::Separate || count($names) !== count($this->names)) {
            return null;
        }

        $allowed = Settings::lines($this->settings->separateParams);

        return array_all($names, fn (string $name): bool => Str::is($allowed, $name)) && $this->isCanonical() ? $this->raw : null;
    }

    /** One order and one value per parameter, so the same page is not saved many times. */
    private function isCanonical(): bool
    {
        $sorted = $this->names;
        sort($sorted);

        return $this->names === array_values(array_unique($sorted)) && preg_match('/^'.self::SAFE.'$/D', $this->raw) === 1;
    }

    private function isIgnored(string $name): bool
    {
        // An encoded name could hide a reserved one, and so could a dot, which PHP reads as `_`.
        if (preg_match('/^'.self::SAFE_NAME.'$/D', $name) !== 1 || in_array($name, self::reserved(), true)) {
            return false;
        }

        return $this->settings->queryMode() === QueryMode::Ignore || Str::is(Settings::lines($this->settings->ignoredParams), $name);
    }
}
