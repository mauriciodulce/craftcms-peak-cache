<?php

namespace MauricioDulce\PeakCache\Enums;

enum QueryMode: string
{
    case Bypass = 'bypass';
    case Separate = 'separate';
    case Ignore = 'ignore';

    public function label(): string
    {
        return match ($this) {
            self::Bypass => 'Do not cache the URL',
            self::Separate => 'Save a separate page, only for the parameters listed below',
            self::Ignore => 'Serve the same page as without parameters',
        };
    }
}
