<?php

namespace MauricioDulce\PeakCache\Utilities;

use CraftCms\Cms\Ui\Ui;
use CraftCms\Cms\Utility\Utility;
use MauricioDulce\PeakCache\Cp\CacheScreen;
use Override;

class CacheUtility extends Utility
{
    #[Override]
    public static function displayName(): string
    {
        return 'Page Cache';
    }

    #[Override]
    public static function id(): string
    {
        return 'peak-cache';
    }

    #[Override]
    public static function icon(): string
    {
        return 'gauge-high';
    }

    #[Override]
    public static function ui(): Ui
    {
        return app(CacheScreen::class)->ui();
    }
}
