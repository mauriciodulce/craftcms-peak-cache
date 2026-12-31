<?php

namespace MauricioDulce\PeakCache\Data;

use MauricioDulce\PeakCache\Enums\SkipReason;

/** What a generator got for one address. */
final readonly class GeneratedPage
{
    /**
     * @param  int|null  $status  Null when there was no response.
     * @param  string|null  $result  The value of the `X-Peak-Cache` header.
     */
    public function __construct(public ?int $status, public ?string $result = null) {}

    public function isSaved(): bool
    {
        return $this->result === 'saved';
    }

    /** The address has no page of its own any more. */
    public function isGone(): bool
    {
        return $this->status !== null && ($this->status === 404 || $this->status === 410 || ($this->status >= 300 && $this->status < 400));
    }

    public function reason(): SkipReason
    {
        return $this->status === 200
            ? SkipReason::tryFrom(trim(explode('=', explode(';', (string) $this->result, 2)[1] ?? '')[0])) ?? SkipReason::Unreachable
            : SkipReason::Unreachable;
    }
}
