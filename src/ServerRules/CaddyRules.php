<?php

namespace MauricioDulce\PeakCache\ServerRules;

final class CaddyRules
{
    public static function render(RuleValues $values): string
    {
        $headers = implode("\n        ", array_map(fn (string $name): string => "not header {$name} *", $values->headers()));
        $encodings = trim(($values->hasBrotli() ? 'br ' : '').($values->hasGzip() ? 'gzip' : ''));
        $server = $encodings === '' ? 'file_server' : "file_server {\n            precompressed {$encodings}\n        }";
        $blocks = [self::block('peakCache', '', $values->ignoredQuery(), $values, $headers, $server)];

        if ($values->savedQuery() !== null) {
            $blocks[] = self::block('peakCacheQuery', $values->queryFolder().'{query}', $values->savedQuery(), $values, $headers, $server);
        }

        $blocks = implode("\n\n", $blocks);

        return <<<CADDY
        # Peak Cache. In the site block, with a `root` directive. It also works in FrankenPHP.
        route {
            respond {$values->folder()}/* 404

        {$blocks}
        }
        CADDY;
    }

    private static function block(string $name, string $folder, string $query, RuleValues $values, string $headers, string $server): string
    {
        $paths = $values->homePaths() === null
            ? "not path_regexp \"{$values->otherPaths()}\""
            : "expression `!{path}.matches(\"{$values->otherPaths()}\") || {path}.matches(\"{$values->homePaths()}\")`";
        $file = "{$values->folder()}/{host}{path}{$folder}/index.html";

        return <<<CADDY
            @{$name} {
                method GET HEAD
                not header_regexp Cookie "{$values->cookies()}"
                {$headers}
                not header_regexp Sec-Fetch-Dest "^[^d]|^document.|^d[^o]"
                not header_regexp Accept "{$values->json()}"
                {$paths}
                vars_regexp {query} "{$query}"
                not vars_regexp {query} "{$values->reservedQuery()}"
                file {$file}
            }
            handle @{$name} {
                rewrite {$file}
                header Content-Type "text/html; charset=utf-8"
                header Cache-Control "{$values->cacheControl()}"
                header X-Peak-Cache "hit"
                {$server}
            }
        CADDY;
    }
}
