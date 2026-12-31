# Installation

1. Install the plugin. It creates three tables: the pages, their tags and the recent changes.
2. Check that the base URL of each site is absolute, such as `https://example.com`, and that it is the address that visitors use, with the same scheme. Behind a load balancer, the site has to [trust it](https://laravel.com/docs/requests#configuring-trusted-proxies). If not, every page says `skip; address`.
3. Run the scheduler every minute. Without it, a page does not change when an entry goes live or expires.

   ```
   * * * * * cd /path/to/site && php artisan schedule:run >> /dev/null 2>&1
   ```

4. Run a queue worker, with `queue:work` or Horizon. With the `sync` queue the cache works too, but changed pages are always removed, and saved again on their next visit.
5. Add the cache folder to `.gitignore`: `/public/cache`.
6. Turn on “Cache pages” in the settings of the plugin.
7. Open a page twice in a private window and look at its `X-Peak-Cache` header: first `saved`, then `hit`.
8. Add the [server rules](server-rules.md).

While the Vite development server runs, nothing is saved, so the cache does not get in the way of local development.

## The folder

The pages go in `public/cache/peak-cache`. The plugin puts a file called `.peak-cache` inside, and only writes to and empties a folder that has it. It refuses a folder that already has other files. Do not delete that file.

## Uninstalling

Disable or uninstall the plugin in Craft **before** you remove it with Composer: that empties the folder and the proxy. If you removed it with Composer first, delete the folder by hand, because the server rules would keep serving it. Then take the rules out of your web server.
