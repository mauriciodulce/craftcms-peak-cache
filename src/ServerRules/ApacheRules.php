<?php

namespace MauricioDulce\PeakCache\ServerRules;

final class ApacheRules
{
    public static function render(RuleValues $values): string
    {
        $folder = ltrim($values->folder(), '/');
        $conditions = self::conditions($values);
        $hosts = $values->hosts();
        $saved = $values->savedQuery() === null ? '' : <<<APACHE


            {$conditions}
            RewriteCond %{ENV:PEAK_CACHE} ^$
            RewriteCond %{QUERY_STRING} {$values->savedQuery()}
            RewriteCond %{HTTP_HOST} ^({$hosts})(:[0-9]+)?$
            RewriteRule ^ - [E=PEAK_CACHE:/{$folder}/%1%{REQUEST_URI}{$values->queryFolder()}%{QUERY_STRING}]
        APACHE;

        $files = '';

        foreach ([...$values->hasBrotli() ? ['br' => 'br'] : [], ...$values->hasGzip() ? ['gz' => 'gzip'] : []] as $extension => $encoding) {
            $files .= <<<APACHE

                RewriteCond %{ENV:PEAK_CACHE} .
                RewriteCond %{HTTP:Accept-Encoding} \b{$encoding}\b
                RewriteCond %{DOCUMENT_ROOT}%{ENV:PEAK_CACHE}/index.html -f
                RewriteCond %{DOCUMENT_ROOT}%{ENV:PEAK_CACHE}/index.html.{$extension} -f
                RewriteRule ^ %{ENV:PEAK_CACHE}/index.html.{$extension} [L,E=no-gzip:1,E=no-brotli:1]

            APACHE;
        }

        return <<<APACHE
        # Peak Cache. At the top of `.htaccess`, before the other rules. It needs mod_rewrite and mod_headers.
        <IfModule mod_rewrite.c>
            RewriteEngine On

            RewriteCond %{ENV:REDIRECT_STATUS} ^$
            RewriteRule ^{$folder}/ - [R=404,L]

            {$conditions}
            RewriteCond %{QUERY_STRING} "{$values->ignoredQuery()}"
            RewriteCond %{HTTP_HOST} ^({$hosts})(:[0-9]+)?$
            RewriteRule ^ - [E=PEAK_CACHE:/{$folder}/%1%{REQUEST_URI}]{$saved}
        {$files}
            RewriteCond %{ENV:PEAK_CACHE} .
            RewriteCond %{DOCUMENT_ROOT}%{ENV:PEAK_CACHE}/index.html -f
            RewriteRule ^ %{ENV:PEAK_CACHE}/index.html [L]
        </IfModule>
        <If "%{REQUEST_URI} =~ m#^/{$folder}/#">
            RemoveType .gz .br
            RemoveEncoding .gz .br
            RemoveLanguage .br
            ForceType "text/html; charset=utf-8"
            Header set Cache-Control "{$values->cacheControl()}"
            Header set X-Peak-Cache "hit"
            Header merge Vary "Accept-Encoding"
            Header set Content-Encoding "gzip" "expr=%{REQUEST_URI} =~ /\.gz$/"
            Header set Content-Encoding "br" "expr=%{REQUEST_URI} =~ /\.br$/"
        </If>
        APACHE;
    }

    private static function conditions(RuleValues $values): string
    {
        return implode("\n    ", [
            'RewriteCond %{REQUEST_METHOD} ^(GET|HEAD)$',
            "RewriteCond %{HTTP_COOKIE} \"!{$values->cookies()}\"",
            ...array_map(fn (string $name): string => "RewriteCond %{HTTP:{$name}} ^$", $values->headers()),
            "RewriteCond %{HTTP:Sec-Fetch-Dest} {$values->destination()}",
            "RewriteCond %{HTTP_ACCEPT} !{$values->json()}",
            ...$values->homePaths() === null ? [] : ["RewriteCond %{REQUEST_URI} {$values->homePaths()} [OR]"],
            "RewriteCond %{REQUEST_URI} !{$values->otherPaths()}",
            "RewriteCond %{QUERY_STRING} !{$values->reservedQuery()}",
        ]);
    }
}
