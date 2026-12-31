> 🚧 **Under construction.** This is an early draft of Peak Cache for Craft CMS 6, which is still in beta.

# Craft CMS Peak Cache

A full-page static cache for Craft CMS. It saves each page as an HTML file under the web root, so nginx, Apache or Caddy can answer without starting PHP. When content changes, only the pages that show it are refreshed.

- Follows Craft's own cache tags: entries, assets, globals, relations, project config, expiry dates and pending entries.
- Never saves or serves a page to a visitor with a session, and never saves a preview, a token, a cookie or a form result.
- Removes the changed pages, or keeps the old ones until the queue has made the new ones.
- A control panel section, a utility and a widget, with permissions, diagnostics and recommendations.
- Tested rules for nginx, Apache and Caddy. Without them, PHP serves the saved pages.
- Purges Cloudflare, and other proxies with a small class.

[Read the docs](docs/README.md).

## How to Install

It needs PHP 8.5 and Craft CMS 6.

```bash
composer config repositories.craftcms-peak-cache vcs https://github.com/mauriciodulce/craftcms-peak-cache
composer require mauriciodulce/craftcms-peak-cache:dev-main
php artisan craft:plugin:install craftcms-peak-cache
```

The cache starts turned off. Read [the installation](docs/installation.md) before you turn it on.

## Contributing
Contributions and discussions are always welcome, no matter how large or small.

## License
Peak Cache is licensed under the GNU General Public License v3.0. Please see [License File](LICENSE) for more information. Craft CMS itself is commercial software and has its own license.

Peak Cache is an independent project. It is not affiliated with Blitz or its authors.
