<?php

namespace MauricioDulce\PeakCache\Enums;

enum RefreshMode: string
{
    case Clear = 'clear';
    case ClearAndGenerate = 'clearAndGenerate';
    case KeepAndGenerate = 'keepAndGenerate';

    public function label(): string
    {
        return match ($this) {
            self::Clear => 'Remove the page, and save it again on its next visit',
            self::ClearAndGenerate => 'Remove the page, and save it again in the background',
            self::KeepAndGenerate => 'Keep serving the old page until the new one is ready',
        };
    }
}
