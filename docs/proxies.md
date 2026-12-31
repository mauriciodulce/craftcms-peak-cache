# Proxies and Cloudflare

A proxy in front of the site can keep the pages too. The plugin only lets it when it can also remove them.

1. Create an API token in Cloudflare with the “Cache Purge” permission of the zone, and nothing else.
2. Put it in the environment, never in the settings: `CLOUDFLARE_API_TOKEN` and `CLOUDFLARE_ZONE_ID`.
3. Choose Cloudflare in the “Proxy” tab, and press “Test the proxy”.
4. In Cloudflare, add a cache rule for the site that makes HTML eligible for cache, respects the origin's headers, and **bypasses the cache when the request has the session cookie** of the site or a `remember_*` cookie. By default Cloudflare does not cache HTML.

Without that last condition, a signed-in visitor gets the public page from Cloudflare. They never get the page of another person: PHP marks those as private.

With a proxy:

- Pages have an `s-maxage`, which never goes past the date when their content expires. The pages that the web server sends have the one of the settings, so with dates that matter to the minute, use a low number.
- An address with ignored parameters, such as `?utm_source=`, goes to PHP and is not kept by the proxy, because nothing could remove it.
- The removal of old pages goes through the queue. Refreshing one site purges its pages one by one, and everything purges the zone.
