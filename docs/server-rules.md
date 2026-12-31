# Server rules

Without rules, PHP starts for each visit but Craft's templates and queries do not run. With them, the web server sends the file and PHP does not start.

The rules have the values of your site: its host names, its session cookie, its parameters. Print them with a command, or copy them from **Cache → Server rules**:

```bash
php artisan peak-cache:rules nginx
php artisan peak-cache:rules apache
php artisan peak-cache:rules caddy
```

Print them **in the environment that will use them**, and again after a change in the sites, in `SESSION_COOKIE` or in the settings of the plugin.

| Server | Where they go |
| --- | --- |
| nginx | In the `server` block, before its `location` blocks. It needs `gzip_static`, which most packages have. |
| Apache | At the top of `public/.htaccess`. It needs `mod_rewrite` and `mod_headers`. |
| LiteSpeed | The rules of Apache. |
| Caddy, FrankenPHP | In the site block, with a `root` directive. |

Check them with `curl -I https://example.com/`. A page that the web server sent has `X-Peak-Cache: hit` and no trace of PHP. If PHP answers saved pages, the panel says so.

## Your own headers

A file has no headers of its own. If your site sends headers such as `Strict-Transport-Security` or `X-Frame-Options`:

- From the web server: in nginx, repeat them in the `location` of the rules, because an `add_header` there replaces the ones above it. Apache and Caddy keep them.
- From PHP: a page with a header that would be lost is **not saved**, and the panel names the header. Send it from the web server, and then add its name to “Response headers that can be lost”.

A `Content-Security-Policy` with a nonce cannot be cached: each visitor needs another one.

## Brotli

It needs the `brotli` extension of PHP to write the copies. Apache and Caddy then send them. In nginx, install `ngx_brotli` and remove the `#` from the `brotli_static` line.
