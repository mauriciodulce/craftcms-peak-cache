# What is saved, and what is not

When in doubt, a page is not saved. The `X-Peak-Cache` header says what happened: `saved`, `hit`, or `skip` with the reason.

Only a `GET` for a `200` of UTF-8 HTML, on the address of one of the sites, is saved. Never:

- The control panel, action requests, previews and any address with a Craft token.
- A visitor with the session cookie of the site, with a “remember me” cookie or with a cookie from the settings. They also never **get** a saved page.
- A response that sets a cookie. A form with `@csrf` starts a session, so its page is not saved: see [forms](forms.md).
- A response that Craft says cannot be cached, such as one that calls `ResponseHeaders::cacheControl()->preventCaching()`, or that has an image that is not ready.
- A request with a body, with a header that is not known, or that comes from a script or a frame. This keeps out the fragments of htmx, Turbo, Livewire, Inertia and others.
- A response with a header that a file would lose.
- A page whose content changed while it was rendering.

To leave a page out from its template:

```blade
@php(CraftCms\Cms\Support\Facades\ResponseHeaders::cacheControl()->preventCaching())
```

Or list its address in “Excluded pages”: `account/*`.

## Parameters

| Option | `/news?page=2` or any other parameter |
| --- | --- |
| Do not cache | PHP answers. This is the default. |
| Separate pages | Each allowed parameter gets its own page. |
| Ignore | Everybody gets the page without parameters. Only for a site that does not use them. |

The usual campaign parameters (`utm_*`, `gclid` and others) are ignored: the visitor gets the saved page without them. If the page is not saved yet, that visit does not save it, because the page could print its own address. Craft's tokens and page numbers are never ignored.

## Pages that depend on the visitor

The cache cannot know that a page printed something from the request. These pages need `preventCaching()`, a cookie or header in the settings, or a [part for each visitor](forms.md):

- The country or the IP of the visitor.
- `Accept-Language`, the browser, or whether it is a phone. Responsive CSS is fine.
- `Referer`.
- A random order, or “3 minutes ago”.

If the page sends a `Vary` header with one of them, it is not saved.
