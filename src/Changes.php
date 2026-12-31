<?php

namespace MauricioDulce\PeakCache;

use Illuminate\Support\Facades\DB;

/** What changed lately, so a page that was rendering at that moment is not kept. */
class Changes
{
    public const string TABLE = 'peakcache_changes';

    public const string EVERYTHING = '*';

    public static function site(int $siteId): string
    {
        return "site:{$siteId}";
    }

    public static function page(string $hash): string
    {
        return "page:{$hash}";
    }

    /** Fits any tag in its indexed column. */
    public static function normalize(string $tag): string
    {
        return strlen($tag) <= 191 ? $tag : 'hash:'.hash('xxh128', $tag);
    }

    /**
     * @param  iterable<string>  $tags
     * @return list<string>
     */
    public static function normalizeAll(iterable $tags): array
    {
        return array_values(array_unique(array_map(self::normalize(...), [...$tags])));
    }

    public function last(): int
    {
        return (int) DB::table(self::TABLE)->useWritePdo()->max('id');
    }

    /** @param list<string> $tags */
    public function record(array $tags): void
    {
        $now = now('UTC');

        foreach (array_chunk($tags, 500) as $chunk) {
            DB::table(self::TABLE)->insert(array_map(fn (string $tag): array => ['tag' => $tag, 'dateCreated' => $now], $chunk));
        }
    }

    /**
     * @param  list<string>  $tags
     *
     * @phpstan-impure
     */
    public function happenedSince(int $id, array $tags): bool
    {
        return array_any(
            array_chunk($tags, 500),
            fn (array $chunk): bool => DB::table(self::TABLE)->useWritePdo()->where('id', '>', $id)->whereIn('tag', $chunk)->exists(),
        );
    }

    /** The last one stays, because some databases would give its ID again. */
    public function prune(): void
    {
        DB::table(self::TABLE)->where('id', '<', $this->last())->where('dateCreated', '<', now('UTC')->subDay())->delete();
    }
}
