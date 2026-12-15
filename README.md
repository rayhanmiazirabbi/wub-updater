# WUB Updater

Updates a WordPress theme or plugin from its **public GitHub releases**, through
WordPress's own Dashboard → Updates screens, one-click updates and automatic
updates. No third-party plugin on the site, no GitHub API calls, no tokens.

Used by the WUB Shop theme and the WUB Commerce Engine plugin. Plan and design:
`docs/plan/12-auto-updates.md` in the theme repository.

## How it works

1. The release workflow of the package attaches `<slug>-<version>.zip`,
   `<slug>-<version>.zip.sha256` and `info.json` to a GitHub release.
2. The package header has `Update URI: https://github.com/<owner>/<repo>`.
   WordPress therefore never offers a same-slug wordpress.org package, and asks
   the `update_{themes|plugins}_github.com` filter instead.
3. This library answers that filter from
   `https://github.com/<owner>/<repo>/releases/latest/download/info.json`
   (a release download, not the rate-limited REST API).
4. When WordPress downloads the zip, the library verifies its SHA-256 against
   the manifest and aborts the update on mismatch.

Safety rules:

- The manifest is rejected unless its `slug` matches and its `package` is this
  repository's release asset for exactly the manifest's version (HTTPS,
  `github.com/<owner>/<repo>/releases/download/v<version>/<file>.zip`).
- Checks are cached for 12 hours (ETag revalidation after that). Failed checks
  retry after 1 hour and keep serving the last good manifest. Nothing throws
  or shows errors in the admin.
- A release whose `wc_requires` is newer than the active WooCommerce is not
  offered. WordPress itself handles `requires` and `requires_php`.
- Hooks load only in wp-admin, cron and WP-CLI.
- Dashboard → Updates → "Check again" also refetches the manifest.

## Install

The package is not on Packagist. Add the repository to the consumer's
`composer.json`:

```json
{
	"repositories": [
		{ "type": "vcs", "url": "https://github.com/rayhanmiazirabbi/wub-updater" }
	],
	"require": {
		"wub/updater": "^1.0"
	}
}
```

Release zips must ship `vendor/` from `composer install --no-dev`.

## Use

Theme (`functions.php`, after the Composer autoloader):

```php
\WubUpdater\V1\Updater::boot(
	\WubUpdater\V1\Package::theme( 'wub-shop', WUB_SHOP_VERSION, 'rayhanmiazirabbi/wub-shop' )
);
```

Plugin (main file):

```php
\WubUpdater\V1\Updater::boot(
	\WubUpdater\V1\Package::plugin( plugin_basename( __FILE__ ), WUB_ENGINE_VERSION, 'rayhanmiazirabbi/wub-commerce-engine' )
);
```

## Compatibility

Classes live in `WubUpdater\V1`. When the theme and the plugin each bundle a
copy, whichever loads first serves both, so every `1.x` release must stay
backward compatible with the public API above. A breaking change ships as a
new `WubUpdater\V2` namespace, which can load next to `V1`.

## Development

```bash
composer install
composer lint      # PHPCS (WordPress standard)
composer analyse   # PHPStan level 8
composer test      # PHPUnit
```
