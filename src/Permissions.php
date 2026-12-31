<?php

namespace MauricioDulce\PeakCache;

use CraftCms\Cms\User\Data\Permission;

final class Permissions
{
    public const string VIEW = 'peakCache:view';

    public const string REFRESH = 'peakCache:refresh';

    public const string GENERATE = 'peakCache:generate';

    public const string CLEAR = 'peakCache:clear';

    public const string PURGE = 'peakCache:purge';

    /** @return list<Permission> */
    public static function all(): array
    {
        return [
            new Permission(self::VIEW, 'See the cached pages', 'With their tags, their parameters and why some of them were not saved.'),
            new Permission(self::REFRESH, 'Refresh pages'),
            new Permission(self::GENERATE, 'Generate every page'),
            new Permission(self::CLEAR, 'Remove every page'),
            new Permission(self::PURGE, 'Empty the proxy'),
        ];
    }
}
