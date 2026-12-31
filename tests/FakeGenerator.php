<?php

namespace MauricioDulce\PeakCache\Tests;

use Closure;
use MauricioDulce\PeakCache\Data\GeneratedPage;
use MauricioDulce\PeakCache\GenerationToken;
use MauricioDulce\PeakCache\Generators\Generator;

/** Calls the application of the test. */
class FakeGenerator implements Generator
{
    /** @var (Closure(string): ?GeneratedPage)|null */
    public static ?Closure $answer = null;

    /** @var list<list<string>> */
    public static array $calls = [];

    public function generate(array $urls, int $timeout): array
    {
        self::$calls[] = $urls;
        $pages = [];

        foreach ($urls as $url) {
            $pages[$url] = (self::$answer !== null ? (self::$answer)($url) : null) ?? $this->visit($url);
        }

        return $pages;
    }

    private function visit(string $url): GeneratedPage
    {
        $response = test()->get($url, [GenerationToken::HEADER => GenerationToken::for($url)]);

        return new GeneratedPage($response->getStatusCode(), $response->headers->get('X-Peak-Cache'));
    }
}
