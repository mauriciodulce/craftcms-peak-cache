<?php

namespace MauricioDulce\PeakCache\ServerRules;

final class NginxRules
{
    public static function render(RuleValues $values): string
    {
        $headers = implode("\n", array_map(
            fn (string $name): string => 'if ($http_'.str_replace('-', '_', strtolower($name)).' != "") { set $peak_cache ""; }',
            $values->headers(),
        ));
        $paths = "if (\$uri ~ \"{$values->otherPaths()}\") { set \$peak_cache_path \"\"; }";

        if ($values->homePaths() !== null) {
            $paths .= "\nif (\$uri ~ \"{$values->homePaths()}\") { set \$peak_cache_path \"on\"; }";
        }

        $saved = $values->savedQuery() === null ? '' : <<<NGINX

        if (\$args ~ "{$values->savedQuery()}") { set \$peak_cache_query "{$values->queryFolder()}\$args"; }
        if (\$args = "") { set \$peak_cache_query ""; }
        NGINX;
        $gzip = $values->hasGzip() ? "\n    gzip_static on;\n    gzip_vary on;" : '';
        // Not every nginx has this module, and without it the whole file fails.
        $brotli = $values->hasBrotli() ? "\n    # brotli_static on; # With ngx_brotli" : '';

        return <<<NGINX
        # Peak Cache. In the `server` block, before its `location` blocks.
        set \$peak_cache "";
        set \$peak_cache_path "on";
        set \$peak_cache_query "/off";
        if (\$request_method ~ "^(GET|HEAD)$") { set \$peak_cache "on"; }
        if (\$http_cookie ~ "{$values->cookies()}") { set \$peak_cache ""; }
        {$headers}
        if (\$http_sec_fetch_dest !~ "{$values->destination()}") { set \$peak_cache ""; }
        if (\$http_accept ~ "{$values->json()}") { set \$peak_cache ""; }
        {$paths}{$saved}
        if (\$args ~ "{$values->ignoredQuery()}") { set \$peak_cache_query ""; }
        if (\$args ~ "{$values->reservedQuery()}") { set \$peak_cache ""; }
        set \$peak_cache_file "{$values->folder()}/\$host\$uri\$peak_cache_query/index.html";
        if (\$peak_cache_path = "") { set \$peak_cache ""; }
        if (\$peak_cache != "on") { set \$peak_cache_file "{$values->folder()}/off"; }
        if (-f \$document_root\$peak_cache_file) { rewrite ^ \$peak_cache_file last; }

        location ^~ {$values->folder()}/ {
            internal;
            types { }
            default_type "text/html; charset=utf-8";{$gzip}{$brotli}
            # The headers of your `server` block do not reach this one. Repeat here the ones you need.
            add_header Cache-Control "{$values->cacheControl()}";
            add_header X-Peak-Cache "hit";
            try_files \$uri /index.php?\$query_string;
        }
        NGINX;
    }
}
