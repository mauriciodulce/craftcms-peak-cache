<?php

namespace MauricioDulce\PeakCache\Http\Controllers;

use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use MauricioDulce\PeakCache\Refresher;
use MauricioDulce\PeakCache\Settings;

/** Lets another system refresh the cache with a key. */
class ApiController
{
    private const int MIN_KEY = 32;

    public function __construct(private readonly Refresher $refresher, Settings $settings, Request $request)
    {
        $key = Settings::secret($settings->apiKey);

        abort_if($key === null || strlen($key) < self::MIN_KEY, 404);
        abort_unless(hash_equals($key, (string) $request->bearerToken()), 401);
    }

    public function refresh(Request $request): JsonResponse
    {
        $input = $request->validate([
            'urls' => ['array', 'max:100'],
            'urls.*' => ['string', 'max:2000'],
            'tags' => ['array', 'max:100'],
            'tags.*' => ['string', 'max:2000'],
            'site' => ['string'],
        ]);
        $urls = array_values($input['urls'] ?? []);
        $tags = array_values($input['tags'] ?? []);

        return new JsonResponse(['pages' => $urls === [] && $tags === []
            ? $this->refresher->refreshAll($this->siteId($input['site'] ?? null))
            : $this->refresher->refreshUrls($urls) + ($tags === [] ? 0 : $this->refresher->refreshTags($tags)),
        ]);
    }

    public function clear(Request $request): JsonResponse
    {
        $input = $request->validate(['site' => ['string']]);
        $this->refresher->clear($this->siteId($input['site'] ?? null));

        return new JsonResponse(['cleared' => true]);
    }

    private function siteId(?string $handle): ?int
    {
        return $handle === null ? null : (int) (Sites::getSiteByHandle($handle, true)->id ?? abort(422, 'Unknown site.'));
    }
}
