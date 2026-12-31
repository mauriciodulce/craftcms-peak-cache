<?php

[, $server, $scenario, $port] = $argv;

/** @param list<string> $headers */
function ask(string $path, array $headers = [], string $method = 'GET', string $host = 'localhost'): array
{
    global $port;
    $curl = curl_init("http://127.0.0.1:{$port}{$path}");
    $received = [];
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_PATH_AS_IS => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_NOBODY => $method === 'HEAD',
        CURLOPT_HTTPHEADER => ["Host: {$host}", ...$headers],
        CURLOPT_HEADERFUNCTION => function ($curl, string $line) use (&$received): int {
            [$name, $value] = array_pad(explode(':', $line, 2), 2, '');
            $received[strtolower($name)] = trim($value);

            return strlen($line);
        },
    ]);

    return ['body' => (string) curl_exec($curl), 'status' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'headers' => $received];
}

$failures = 0;
$checks = 0;

function check(string $name, bool $passes, mixed $got = null): void
{
    global $failures, $checks, $server, $scenario;
    $checks++;

    if (! $passes) {
        $failures++;
        fwrite(STDERR, "FAILED {$server} / {$scenario}: {$name}: ".json_encode($got, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)."\n");
    }
}

function saved(string $path, string $text, array $headers = [], string $host = 'localhost'): void
{
    $answer = ask($path, $headers, host: $host);
    check("saved {$path} ".implode(' ', $headers), $answer['status'] === 200 && $answer['body'] === "SAVED {$text} é", $answer);
}

function php(string $path, array $headers = [], string $method = 'GET', string $host = 'localhost'): void
{
    $answer = ask($path, $headers, $method, $host);
    check("PHP {$method} {$path} ".implode(' ', $headers), str_starts_with($answer['body'], "PHP {$method} /"), $answer);
    check("no saved headers {$path}", ! isset($answer['headers']['x-peak-cache']), $answer);
}

$slash = $scenario === 'folder' ? '/' : '';

saved('/', 'home');
saved("/about{$slash}", 'about');
saved("/caf%C3%A9/a%20b{$slash}", 'accents');
saved("/about{$slash}", 'about', ['Cookie: other=1; site_session_other=2']);
saved("/about{$slash}", 'about', ['Accept: text/html,application/json;q=0.9']);

saved("/about{$slash}", 'about', ['Sec-Fetch-Dest: document']);

$answer = ask("/about{$slash}");
check('content type', strtolower($answer['headers']['content-type'] ?? '') === 'text/html; charset=utf-8', $answer);
check('cache control', str_starts_with($answer['headers']['cache-control'] ?? '', 'public, max-age='), $answer);
check('mark', ($answer['headers']['x-peak-cache'] ?? '') === 'hit', $answer);
check('not modified', ask("/about{$slash}", ['If-None-Match: '.($answer['headers']['etag'] ?? '-')])['status'] === 304, $answer);

$answer = ask("/about{$slash}", ['Accept-Encoding: gzip']);
check('gzip', ($answer['headers']['content-encoding'] ?? '') === 'gzip' && @gzdecode($answer['body']) === 'SAVED about é' && strtolower($answer['headers']['content-type']) === 'text/html; charset=utf-8' && str_contains(strtolower($answer['headers']['vary'] ?? ''), 'accept-encoding'), $answer['headers']);

$answer = ask("/about{$slash}", method: 'HEAD');
check('HEAD', $answer['status'] === 200 && $answer['body'] === '' && ($answer['headers']['x-peak-cache'] ?? '') === 'hit', $answer);

foreach (['POST', 'PUT', 'DELETE', 'OPTIONS'] as $method) {
    php("/about{$slash}", method: $method);
}

foreach ([
    'Cookie: site_session=abc', 'Cookie: a=1; site_session=abc', 'Cookie: a=1;site_session=abc', 'Cookie: remember_craft_123=abc', 'Authorization: Basic YTpi', 'X-Craft-Site: 2', 'X-Craft-Token: a', 'X-Craft-Site-Token: a',
    'Precognition: true', 'X-Requested-With: XMLHttpRequest', 'X-Inertia: true', 'X-Peak-Cache-Refresh: abc', 'Accept: application/json',
    'HX-Request: true', 'Turbo-Frame: main', 'X-PJAX: true', 'X-Livewire: 1', 'Sec-Fetch-Dest: empty', 'Sec-Fetch-Dest: iframe',
] as $header) {
    php("/about{$slash}", [$header]);
}

if ($scenario === 'default') {
    php('/about', ['Cookie: member_x=1']);
    php('/about', ['X-Tenant: a']);
}

php("/missing{$slash}");
php("/about{$slash}", host: 'evil.example');
php("/about{$slash}?token=abc");
php("/about{$slash}?utm_source=a&token=abc");
php("/about{$slash}?%74oken=abc");
php($slash === '' ? '/about/' : '/about');
check('another file', ask('/robots.txt')['body'] === 'ROBOTS');

foreach (['/cache/peak-cache/localhost/about/index.html', '/cache/peak-cache/localhost/about/index.html.gz', '/cache/peak-cache/localhost/about/'] as $path) {
    $answer = ask($path);
    check("direct {$path}", ! str_contains($answer['body'], 'SAVED'), $answer);
}

foreach (['/../about', '/%2e%2e/about', '/about%2F..%2Fgone', '/about%00', '/%5C..%5Cabout'] as $path) {
    $answer = ask($path);
    check("odd path {$path}", $answer['status'] < 500, $answer);
}

match ($scenario) {
    'proxy' => php('/about?utm_source=a'),
    'ignore' => saved('/about?anything=1', 'about'),
    default => saved("/about{$slash}?utm_source=a&gclid=b", 'about'),
};

if ($scenario === 'separate') {
    saved('/news?category=2', 'news 2');
    php('/news?category=3');
    php('/news?category=2&utm_source=a');
    php('/news?category=../../about');
} elseif ($scenario !== 'ignore') {
    php("/news{$slash}?category=2");
}

if ($scenario === 'folder') {
    saved('/fr', 'french');
    saved('/fr/', 'french');
}

echo "{$server} / {$scenario}: ".($checks - $failures)." of {$checks} checks passed\n";
exit($failures === 0 ? 0 : 1);
