<?php

namespace MauricioDulce\PeakCache\View;

use CraftCms\Cms\Support\Facades\Sites;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use MauricioDulce\PeakCache\Plugin;

/** The parts of a saved page that each visitor asks for on their own. */
final class DynamicParts
{
    /** The site encrypts other things with the same key, such as cookies. */
    private const string PURPOSE = 'peak-cache-part:';

    public static function tokenUrl(): string
    {
        return self::url('token');
    }

    /**
     * Encrypted, so nobody can ask for another view or for other data.
     *
     * @param  array<string, mixed>  $data  Only what fits in JSON.
     */
    public static function includeUrl(string $view, array $data = []): string
    {
        return self::url('include').'?part='.rawurlencode(Crypt::encryptString(self::PURPOSE.json_encode([$view, $data], JSON_THROW_ON_ERROR)));
    }

    /** @return array{string, array<string, mixed>}|null */
    public static function read(string $part): ?array
    {
        try {
            $text = Crypt::decryptString($part);
        } catch (DecryptException) {
            return null;
        }

        $value = str_starts_with($text, self::PURPOSE) ? json_decode(substr($text, strlen(self::PURPOSE)), true) : null;

        return is_array($value) && is_string($value[0] ?? null) && is_array($value[1] ?? null) ? [$value[0], $value[1]] : null;
    }

    public static function script(): string
    {
        return Plugin::getInstance()->asset('js/peak-cache.js');
    }

    /** Under the site of the page, so the part is in its language. */
    private static function url(string $path): string
    {
        return rtrim((string) parse_url((string) Sites::getCurrentSite()->getBaseUrl(), PHP_URL_PATH), '/')."/peak-cache/{$path}";
    }
}
