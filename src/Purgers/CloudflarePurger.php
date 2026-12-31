<?php

namespace MauricioDulce\PeakCache\Purgers;

use CraftCms\Cms\Support\Env;
use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use MauricioDulce\PeakCache\Settings;
use RuntimeException;

readonly class CloudflarePurger implements Purger
{
    /** The most that every Cloudflare plan accepts in one call. */
    private const int MAX_URLS = 30;

    public function __construct(private Settings $settings) {}

    public static function label(): string
    {
        return 'Cloudflare';
    }

    public function purge(array $urls): void
    {
        foreach (array_chunk($urls, self::MAX_URLS) as $chunk) {
            $this->check($this->client()->post('purge_cache', ['files' => $chunk]));
        }
    }

    public function purgeEverything(): void
    {
        $this->check($this->client()->post('purge_cache', ['purge_everything' => true]));
    }

    public function test(): void
    {
        // A page that does not exist: a token for the cache alone cannot read anything else.
        $this->purge([rtrim((string) Sites::getPrimarySite()->getBaseUrl(), '/').'/peak-cache-test']);
    }

    private function client(): PendingRequest
    {
        $zone = Env::parse($this->settings->cloudflareZone);
        $token = Settings::secret($this->settings->cloudflareToken);

        if (! is_string($zone) || preg_match('/^[a-f0-9]{32}$/D', $zone) !== 1 || $token === null) {
            throw new RuntimeException('Cloudflare needs a zone ID and an API token. Check their environment variables.');
        }

        return Http::baseUrl("https://api.cloudflare.com/client/v4/zones/{$zone}")->withToken($token)->acceptJson()->timeout(15);
    }

    /** Laravel's own exception could carry the request, and with it the token. */
    private function check(Response $response): void
    {
        if ($response->successful() && $response->json('success') === true) {
            return;
        }

        $message = $response->json('errors.0.message');

        throw new RuntimeException("Cloudflare answered {$response->status()}: ".(is_string($message) ? mb_substr($message, 0, 200) : 'no details'));
    }
}
