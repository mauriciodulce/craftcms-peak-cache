# Deploys

A deploy changes templates, styles and scripts, and nothing announces it. Run this at the end, after `craft:up` and the build of the assets, when the new version is already the live one:

```bash
php artisan peak-cache:deploy
```

It removes every page and generates them again. With `--queue`, the worker generates them. When the cache is off, it only removes the pages.

- **Atomic deploys** with a folder for each release: each release starts with an empty `public/cache`, so nothing old is served. The queue worker and the scheduler have to run in the new release. If you share the folder between releases, run the command after the switch. After a **rollback**, run it too: the old release comes back with its old pages.
- **More than one server:** each one needs its own files, but a change only removes the ones of the server that handles it. Use a shared folder for `public/cache`, or one server.
- **`APP_KEY`:** the private image addresses of Craft and the parts for each visitor are encrypted with it. Run the command after you change it.
- `craft clear-caches` in the panel has “Page cache” as one of its options, and `php artisan cache:clear` does not touch the pages.
- `php artisan down` removes the pages, because the web server would keep serving them.
