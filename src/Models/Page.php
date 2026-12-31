<?php

namespace MauricioDulce\PeakCache\Models;

use Carbon\CarbonImmutable;
use CraftCms\Cms\Shared\Concerns\StoresDatesInUtc;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use MauricioDulce\PeakCache\Enums\SkipReason;

/**
 * @property int $id
 * @property int $siteId
 * @property string $hash
 * @property string $url
 * @property string $uri
 * @property string $query
 * @property string $folder
 * @property int $size
 * @property SkipReason|null $skipped
 * @property CarbonImmutable|null $dateCached
 * @property CarbonImmutable|null $dateExpires
 * @property CarbonImmutable|null $dateQueued
 * @property CarbonImmutable|null $dateClaimed
 */
class Page extends Model
{
    use StoresDatesInUtc;

    public const string TABLE = 'peakcache_pages';

    public const string TAGS_TABLE = 'peakcache_tags';

    public $timestamps = false;

    protected $table = self::TABLE;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'skipped' => SkipReason::class,
            'dateCached' => 'immutable_datetime',
            'dateExpires' => 'immutable_datetime',
            'dateQueued' => 'immutable_datetime',
            'dateClaimed' => 'immutable_datetime',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeCached(Builder $query): void
    {
        $query->whereNotNull('dateCached');
    }

    /** @param Builder<self> $query */
    public function scopeQueued(Builder $query): void
    {
        $query->whereNotNull('dateQueued');
    }

    /**
     * Those that wait since before a moment, or that a process left halfway.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWaitingSince(Builder $query, DateTimeInterface $date): void
    {
        $query->where(fn (Builder $query) => $query->where('dateQueued', '<', $date)->orWhere('dateClaimed', '<', $date));
    }

    /** @return list<string> */
    public function tags(): array
    {
        return array_values(DB::table(self::TAGS_TABLE)->where('pageId', $this->id)->orderBy('tag')->pluck('tag')->map(strval(...))->all());
    }

    public function status(): string
    {
        return match (true) {
            $this->dateQueued !== null || $this->dateClaimed !== null => 'In the queue',
            $this->dateCached !== null => 'Saved',
            $this->skipped !== null => 'Not saved',
            default => 'Waiting for a visit',
        };
    }
}
