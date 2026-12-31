# Control panel, commands and API

## Control panel

- **Cache** and the **Page Cache** utility: how many pages each site has, recommendations, and the buttons to refresh (everything, a site, expired pages, addresses, tags), generate, remove, and empty the proxy.
- **Pages:** every page, with its size, dates and tags, and why it was not saved.
- **Tags** and **Parameters:** which pages have each one.
- **Server rules.**
- **Page Cache** widget for the dashboard.

Each action has its own permission: see the pages, refresh, generate, remove, and empty the proxy.

| | |
| --- | --- |
| Refresh | Follows the refresh mode. |
| Generate | Finds every page, also those that nobody has visited, and saves them again. Needs a queue worker. |
| Remove every page | Deletes the files. The list of pages stays. |
| Forget every page | Deletes the files, and forgets which pages there were. |

## Commands

| | |
| --- | --- |
| `peak-cache:status` | Pages of each site and recommendations. `--skipped` lists the ones that were not saved. |
| `peak-cache:refresh` | Everything, or `--site=`, `--url=` (with `*`) or `--tag=`. |
| `peak-cache:refresh-expired` | The scheduler runs it every minute. |
| `peak-cache:generate` | Every page. `--site=`, `--queue`. |
| `peak-cache:clear` | Removes the pages. `--site=`, `--flush`. |
| `peak-cache:deploy` | See [deploys](deploys.md). |
| `peak-cache:purge` | Empties the proxy. `--test` only checks the credentials. |
| `peak-cache:rules` | `nginx`, `apache` or `caddy`. |

## From another system

Put a key of 32 characters or more in `PEAK_CACHE_API_KEY`. Without it, these addresses do not exist.

```bash
curl -X POST https://example.com/peak-cache/api/refresh \
    -H "Authorization: Bearer $KEY" -H "Content-Type: application/json" \
    -d '{"urls": ["https://example.com/news/*"], "tags": ["weather"]}'
```

With no addresses and no tags it refreshes everything, or one site with `{"site": "handle"}`. `/peak-cache/api/clear` removes everything, or one site.
