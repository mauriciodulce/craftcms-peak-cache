<?php

namespace MauricioDulce\PeakCache\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use MauricioDulce\PeakCache\GenerationToken;

/** Whether a request is only a browser opening an address. Anything unknown is not, because the page could depend on it. */
final class PlainRequest
{
    /** Known ones that ask for something else. The web server rules read this list, because they cannot read the other. */
    public const array PARTIAL_HEADERS = [
        'Authorization',
        'HX-Request',
        'Precognition',
        'Turbo-Frame',
        'X-Alpine-Request',
        'X-Craft-Preview-Token',
        'X-Craft-Site',
        'X-Craft-Site-Token',
        'X-Craft-Token',
        'X-Inertia',
        'X-Livewire',
        'X-PJAX',
        'X-Requested-With',
        'X-Up-Target',
        'X-Up-Version',
    ];

    /** From browsers, crawlers and proxies. */
    private const array ALLOWED_HEADERS = [
        'accept', 'accept-charset', 'accept-encoding', 'accept-language', 'cache-control', 'cdn-loop', 'cf-*', 'connection', 'cookie',
        'device-memory', 'dnt', 'downlink', 'ect', 'forwarded', 'from', 'host', 'if-modified-since', 'if-none-match', 'keep-alive', 'pragma', 'priority',
        'purpose', 'range', 'referer', 'rtt', 'save-data', 'sec-*', 'te', 'traceparent', 'tracestate', 'true-client-ip', 'upgrade-insecure-requests',
        'user-agent', 'via', 'viewport-width', 'x-amz-cf-id', 'x-amzn-trace-id', 'x-client-ip', 'x-cloud-trace-context', 'x-correlation-id', 'x-forwarded-by', 'x-forwarded-for', 'x-forwarded-host', 'x-forwarded-port',
        'x-forwarded-proto', 'x-forwarded-scheme', 'x-forwarded-server', 'x-forwarded-ssl',
        'x-original-forwarded-for', 'x-purpose', 'x-real-ip', 'x-request-id', 'x-request-start', 'x-scheme',
    ];

    /** @param list<string> $extra Other headers that the proxies of the site add. */
    public static function check(Request $request, array $extra = []): bool
    {
        $allowed = [...self::ALLOWED_HEADERS, ...array_map(strtolower(...), $extra), strtolower(GenerationToken::HEADER)];

        return ! self::hasBody($request)
            && in_array($request->headers->get('Sec-Fetch-Dest', 'document'), ['document', ''], true)
            && self::acceptsHtml((string) $request->headers->get('Accept', '*/*'))
            && array_all(self::names($request), fn (string $name): bool => Str::is($allowed, $name) || self::isFromServer($request, $name));
    }

    /** Laravel reads the values of a JSON body also in a GET request. */
    private static function hasBody(Request $request): bool
    {
        return ! in_array($request->headers->get('Content-Length', '0'), ['0', ''], true)
            || $request->headers->has('Transfer-Encoding')
            || $request->getContent() !== '';
    }

    private static function acceptsHtml(string $accept): bool
    {
        return preg_match('#^\s*application/([a-z0-9.-]+\+)?json#i', $accept) !== 1
            && ($accept === '' || preg_match('#text/(html|\*)|\*/\*|application/xhtml#i', $accept) === 1);
    }

    /** An environment variable such as `HTTP_EXPOSE`, which DDEV has, looks like a header and is the same for everybody. */
    private static function isFromServer(Request $request, string $name): bool
    {
        // In classic CGI the headers of the visitor are environment variables too.
        return getenv('GATEWAY_INTERFACE', true) === false
            && ! in_array($name, array_map(strtolower(...), self::PARTIAL_HEADERS), true)
            && getenv('HTTP_'.strtoupper(str_replace('-', '_', $name)), true) === $request->headers->get($name);
    }

    /** @return list<string> PHP adds an empty content type and length to some requests. */
    private static function names(Request $request): array
    {
        return array_values(array_filter(
            array_map(strval(...), $request->headers->keys()),
            fn (string $name): bool => ! in_array($name, ['content-type', 'content-length'], true) || ! in_array($request->headers->get($name), ['', '0', null], true),
        ));
    }
}
