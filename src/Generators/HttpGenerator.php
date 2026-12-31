<?php

namespace MauricioDulce\PeakCache\Generators;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use MauricioDulce\PeakCache\Data\GeneratedPage;
use MauricioDulce\PeakCache\GenerationToken;
use MauricioDulce\PeakCache\Http\Middleware\CachePages;
use Throwable;

class HttpGenerator implements Generator
{
    public function generate(array $urls, int $timeout): array
    {
        $responses = Http::pool(fn (Pool $pool): array => array_map(
            fn (string $url) => $pool->as($url)
                ->withHeaders([GenerationToken::HEADER => GenerationToken::for($url), 'Accept' => 'text/html'])
                ->withoutRedirecting()
                ->connectTimeout(min($timeout, 5))
                ->timeout($timeout)
                ->get($url),
            $urls,
        ));

        $pages = [];

        foreach ($urls as $url) {
            $response = $responses[$url] ?? null;

            if ($response instanceof Throwable) {
                Log::warning("Peak Cache could not generate {$url}: {$response->getMessage()}");
            }

            $pages[$url] = $response instanceof Response
                ? new GeneratedPage($response->status(), $response->header(CachePages::HEADER))
                : new GeneratedPage(null);
        }

        return $pages;
    }
}
