<?php

namespace MauricioDulce\PeakCache\Cp;

use CraftCms\Cms\Database\Table;
use CraftCms\Cms\Element\Contracts\ElementInterface;
use CraftCms\Cms\Support\Facades\EntryTypes;
use CraftCms\Cms\Support\Facades\Sections;
use Illuminate\Support\Facades\DB;

/** Says in words what has to change for a tag to refresh its pages. */
final class TagLabels
{
    /**
     * @param  list<string>  $tags
     * @return array<string, string> By tag.
     */
    public static function for(array $tags): array
    {
        $ids = array_map(intval(...), array_filter(array_map(fn (string $tag): ?string => preg_match('/^element::(\d+)$/D', $tag, $match) === 1 ? $match[1] : null, $tags)));
        $titles = [];

        foreach (array_chunk($ids, 500) as $chunk) {
            $titles += DB::table(Table::ELEMENTS_SITES)->whereIn('elementId', $chunk)->whereNotNull('title')->orderByDesc('id')->pluck('title', 'elementId')->all();
        }

        $labels = [];

        foreach ($tags as $tag) {
            $labels[$tag] = self::label($tag, $titles);
        }

        return $labels;
    }

    /** @param array<array-key, mixed> $titles */
    private static function label(string $tag, array $titles): string
    {
        $parts = explode('::', $tag, 3);

        if ($parts[0] !== 'element') {
            return 'A tag of a plugin or of the site';
        }

        if (! isset($parts[1])) {
            return 'Every element at once';
        }

        if (ctype_digit($parts[1])) {
            $title = $titles[(int) $parts[1]] ?? null;

            return is_string($title) ? "“{$title}”" : "Element {$parts[1]}";
        }

        $name = is_a($parts[1], ElementInterface::class, true) ? $parts[1]::pluralLowerDisplayName() : $parts[1];

        return match (true) {
            ! isset($parts[2]) => "All {$name} at once",
            $parts[2] === '*' => "Any change in {$name}",
            default => self::source($parts[2], $name),
        };
    }

    private static function source(string $source, string $name): string
    {
        [$kind, $id] = array_pad(explode(':', $source, 2), 2, '');
        $label = match ($kind) {
            'section' => Sections::getSectionById((int) $id)?->name,
            'entryType' => EntryTypes::getEntryTypeById((int) $id)?->name,
            default => null,
        };

        return $label === null ? "Any change in {$name} ({$source})" : "Any change in {$name} of “{$label}”";
    }
}
