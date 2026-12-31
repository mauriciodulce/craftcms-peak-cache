# Troubleshooting

Start with `php artisan peak-cache:status --skipped`, and with the `X-Peak-Cache` header of the page.

| Header | What to do |
| --- | --- |
| None | The web server answered with another file, or the plugin is not installed. |
| `skip; address` | The scheme, host or port is not the one of the base URL of a site. Behind a load balancer, trust it. |
| `skip; header` | The request has a header that is not known. If one of your proxies adds it, list it in “Request headers of your proxies”. |
| `skip; cookie` | You have a session. Use a private window. |
| `skip; set-cookie` | Something started a session, often `@csrf` or `session()` in a layout. See [forms](forms.md). |
| `skip; uncacheable` | The page asked not to be cached, or it has an image that is not ready. See below. |
| `skip; response-header=…` | See [your own headers](server-rules.md#your-own-headers). |
| `skip; status` | It is not a `200`. |
| `skip; dev-server` | Vite is running. Stop it and delete `public/hot`. |
| `skip; changed` | It changed while it was rendering. The next visit saves it. |
| `skip; failed` | The file could not be written. See the log. |

## `Cache-Control: no-store` on a page with images

Craft sends it when the address of an image transform is temporary, for one of these reasons:

- **The image is not generated yet.** The first visit starts it, and later visits do not have it. The pages that the plugin generates wait for their images, so `peak-cache:generate` or `peak-cache:deploy` solves it.
- **The page was opened with another host or scheme** than the base URL of the site, for example `http` behind a load balancer that is not trusted. The plugin then says `skip; address`.

If the volumes have no public address, Craft sends every image through PHP. The pages are saved anyway, but each image still starts PHP: give the volumes a public URL.

## Pages are not generated

- “did not respond”: the site cannot reach its own address, because of the network, a password or a certificate. Choose “A PHP process for each page”.
- They stay in the queue: no worker is running.

## An old page

- In one browser only: its own cache. “Seconds that browsers keep a page” should be 0.
- After a deploy: run `peak-cache:deploy`.
- When an entry goes live or expires: the scheduler is not running.
- With data that is not from Craft: [add a tag](refreshing.md#other-data).
- With a changed `.env` or a template edited on the server: `peak-cache:clear`.
