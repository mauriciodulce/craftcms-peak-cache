# Limits, and what was not tested

## Choices

When a choice was between more saved pages and privacy or fresh content, the second won:

- An unknown request header, an unknown response header or a doubt means that the page is not saved. Your site may need two or three names in the settings.
- Anybody with a session gets their pages from PHP, also when the page is the same for everybody.
- A page that fails is removed, and not kept.
- Any change in the project config removes every page.
- The web servers cannot check for unknown headers. They know the usual ones, and they only read files, so the worst case is that a script gets the full public page.

## Limits

- The files are on one disk. There is no storage in S3 or Redis.
- There are no server-side includes. The parts for each visitor use JavaScript.
- Only HTML is saved: no feeds, no JSON, no sitemaps.
- Two sites that only differ in their port are not cached, because their files would be the same.
- An address with a dot at the start of a segment, or that ends like a script, is not saved.
- A page can be served for up to a minute after its content expires, or up to the lifetime of the proxy.

## Not tested

- **Cloudflare** itself: only simulated responses.
- **LiteSpeed** and **FrankenPHP**: only the Apache and Caddy rules, on Apache and Caddy.
- **MariaDB**. The tests pass on PostgreSQL 18 and MySQL 8.4; the real site and the speed were only tried on PostgreSQL.
- **Brotli** copies written by PHP.
- **Several servers** with a shared folder.
- **Windows.**
