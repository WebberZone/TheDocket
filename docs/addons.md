---
title: Add-ons
description: Install and update folder add-ons, or package and publish your own.
section: Running Docket
order: 5
---

On a self-hosted installation, open **Admin → Add-ons**. Choose a ZIP, acknowledge the trust warning, and select **Install add-on**. If prompted to confirm your password, return to the form and select the ZIP again. Add-ons execute PHP with full access to Docket, its data, and its credentials. Install and enable automatic updates only for authors you trust.

Use **Admin → Tools → Check for updates** to check Docket and installed add-ons together. Docket also checks daily when its scheduled update check is enabled. Install a compatible update from Tools or Add-ons, or opt in to automatic updates for each add-on. Automatic updates run for enabled add-ons. Turning an add-on off or deleting its files leaves its database tables and data in place.

The browser needs a writable `addons/` directory (or a writable app root to create it) and a working PHP CLI for an isolated boot check. Set `DOCKET_PHP_BINARY` if PHP needs an explicit path. On a read-only deployment, the operator can deploy the files in `addons/` alongside Docket. On hosted installations, the operator deploys and manages add-ons at the server and customers have no Add-ons screen.

Docket's updater leaves `addons/` in place and checks enabled add-ons against the target Docket version before downloading it. Off-site backups include `addons/` and `storage/app/addon-state/`. Keep both paths when restoring an installation. If an add-on fails during startup, Docket records the error and turns it off. To skip all folder add-ons during recovery, run `php artisan docket:addons:disable`. After addressing the problem, run `php artisan docket:addons:resume` to load the add-ons that are still enabled. Restart any long-running PHP workers after changing add-ons.

## Package an add-on

A ZIP has one top-level directory named with the add-on's ID. The ID uses lowercase letters, digits, hyphens, and underscores, starts with a letter or digit, and is at most 64 characters. The ID in the ZIP and in the manifest must match.

```text
example-brand/
  addon.json
  src/BrandServiceProvider.php
  views/
  migrations/
  assets/
```

Docket loads classes in the manifest's namespace using PSR-4 from `addons/<id>/src/`. Build and package any assets before distributing the ZIP. The server does not run Composer for an add-on. If Laravel already registered the same provider through Composer, Docket skips the folder provider.

Put this manifest in `addons/<id>/addon.json`:

```json
{
  "id": "example-brand",
  "name": "Example Brand",
  "version": "1.0.0",
  "author": "Example",
  "requires": {"docket": ">=0.28.0", "php": ">=8.3"},
  "provider": "Example\\DocketBrand\\BrandServiceProvider",
  "namespace": "Example\\DocketBrand\\",
  "updates": {"github": "example/docket-brand"}
}
```

Use a numeric `major.minor.patch` version, with an optional prerelease suffix such as `-beta.1`. Requirements accept `*`, exact versions, or comparisons with `=`, `!=`, `>`, `>=`, `<`, and `<=`. Separate multiple comparisons with commas or spaces. For example, `>=0.28.0 <1.0.0` requires both comparisons to pass.

The provider extends Laravel's `ServiceProvider` and registers its own routes, views, migrations, menus, and other integrations. Use paths relative to the provider file, such as `__DIR__.'/../views'`, so the add-on can boot from a staging directory. Use normal route middleware for authentication and authorization. Serve CSS and images through an appropriate route or publish only the assets that belong in the public directory. Keep add-on code and private data outside `public/`. Register migration paths through `loadMigrationsFrom()` and use unique migration filenames. Run registered migrations through **Admin → Tools → Run migrations** or `php artisan migrate --force` once the new version is enabled. Keep provider startup free of persistent writes. The isolated boot check runs `register()`, `boot()`, and startup callbacks before Docket switches the active files.

The following provider registers a page and its menu link. The `example-brand::index` view is in `views/index.blade.php`.

```php
namespace Example\DocketBrand;

use App\Services\Hooks;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

final class BrandServiceProvider extends ServiceProvider
{
    public function boot(Hooks $hooks): void
    {
        $this->loadViewsFrom(__DIR__.'/../views', 'example-brand');
        $this->loadMigrationsFrom(__DIR__.'/../migrations');

        Route::view('/example-brand', 'example-brand::index')
            ->middleware(['web', 'auth'])->name('example-brand.index');

        $hooks->addFilter('docket.navigation', function (array $menu): array {
            $menu['manage']['items']['example-brand'] = [
                'label' => 'Example Brand',
                'route' => 'example-brand.index',
                'pattern' => ['example-brand.*'],
            ];

            return $menu;
        });
    }
}
```

## Command palette

Pages in the menu appear in the command palette too. To add or remove other entries, filter `docket.commands`. Entries are keyed by name, and each has a `group`, a `label` and a `url`.

```php
$hooks->addFilter('docket.commands', function (array $commands): array {
    $commands['example-brand-help'] = [
        'group' => 'Example Brand',
        'label' => 'Brand help',
        'url' => route('example-brand.index'),
    ];

    return $commands;
});
```

## Publish updates

For a public GitHub repository, attach an `update.json` file and the packaged ZIP as assets on the latest stable release. Use the uploaded ZIP asset's HTTPS download URL. GitHub's generated source archives typically have a different top-level folder.

For another server, set `"updates": {"url": "https://updates.example.com/example-brand.json"}` in the manifest. Return the same JSON document at that URL. The metadata and download must use HTTPS on every hop, including redirects. License keys are reserved for a future update; neither update source requires a license field in the manifest.

```json
{
  "version": "1.1.0",
  "download": "https://github.com/example/docket-brand/releases/download/v1.1.0/example-brand.zip",
  "sha256": "e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855",
  "requires": {"docket": ">=0.28.0", "php": ">=8.3"},
  "changelog": "Add a compact wordmark."
}
```

Replace the example checksum with the 64-character SHA-256 digest of the exact ZIP being served. The document and ZIP manifest must agree on the version, and both must support the installed Docket and PHP versions. Docket checks the document before downloading and the manifest before loading. Keep update documents at or below 128 KiB and ZIPs at or below 16 MiB. Docket checks the update document again at install time, so the update server can issue a fresh download URL. Docket keeps the last working copy until the updated add-on boots in the web app. If the candidate fails to boot, Docket restores the previous copy.
