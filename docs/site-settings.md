# Site Settings

Site Settings lets administrators manage the identity, footer, social links,
homepage, SEO and tracking code of an Emun installation from the Dashboard
(`/dash/settings`). It uses the CodeIgniter Settings library (namespace
`Site.*`), `Config\Site` for defaults and Shield permissions for access control.
It does not add any database table.

This document covers how the feature works and what a theme (default or
third-party) must do to support it.

- [Architecture](#architecture)
- [Settings reference](#settings-reference)
- [Permissions](#permissions)
- [Routing](#routing)
- [Controller contract](#controller-contract)
- [View variables](#view-variables)
- [Uploaded assets](#uploaded-assets)
- [How assets are resolved](#how-assets-are-resolved)
- [Theme integration](#theme-integration)
- [Open Graph image priority](#open-graph-image-priority)
- [Public registration](#public-registration)
- [Tracking code](#tracking-code)
- [Installation and upgrade](#installation-and-upgrade)
- [Tests](#tests)
- [Limitations and out of scope](#limitations-and-out-of-scope)

---

## Architecture

| Component | Location | Responsibility |
| --- | --- | --- |
| `Config\Site` | `app/Config/Site.php` | Default value of every key. |
| Settings library | `setting('Site.<key>')` | Stores changed values in the existing settings storage. |
| `SettingsController` | `app/Controllers/Dashboard/SettingsController.php` | Per-group authorization, validation, persistence and redirects. |
| `SiteAssetManager` | `app/Libraries/SiteAssetManager.php` | Upload validation, resizing, favicon generation, asset resolving and removal. |
| `RegistrationFilter` | `app/Filters/RegistrationFilter.php` | Blocks public registration when it is switched off. |
| `site_helper.php` | `app/Helpers/site_helper.php` | Helpers used by themes to print the settings. |
| `Config\AuthGroups` | `app/Config/AuthGroups.php` | Settings permissions and their group matrix. |

```text
Dashboard form
        ↓
SettingsController
(permission, validation)
        ↓
SiteAssetManager (uploaded assets only)
        ↓
Settings library (Site.*)
        ↓
Config\Site (default when nothing is saved)
        ↓
site_* helpers
        ↓
Theme templates
```

Site assets are independent of the storage disks. They are always written to
`public/uploads/site/`, are not controlled by `STORAGE_DEFAULT` and are never
recorded in `item_files`. See [Storage and File Management](storage.md).

---

## Settings reference

Read any value with `setting('Site.<key>')`. When no value has been saved,
the Settings library falls back to the property of the same name in
`app/Config/Site.php`.

### General / Site Identity

| Key | Type | Default | Notes |
| --- | --- | --- | --- |
| `siteTitle` | string | `Emun` | 3–100 characters. |
| `siteTagline` | string | `A home for your digital collection` | Up to 255 characters. |
| `siteDesc` | string | Config default | Up to 500 characters. Used as the meta description. |
| `siteLogo` | string | empty | Relative path of the uploaded logo. Empty means the theme's default logo. |
| `siteFavicon` | string | empty | Relative path of the favicon source image. Empty means the theme's default favicon. |
| `contactEmail` | string | empty | Valid email address. |

### Users & Registration

| Key | Type | Default | Notes |
| --- | --- | --- | --- |
| `enableRegistration` | bool | `true` | Turns public registration on or off. See [Public registration](#public-registration). |

### Footer

| Key | Type | Default | Notes |
| --- | --- | --- | --- |
| `footerInfo` | string | empty | Plain text, up to 2000 characters. |
| `copyrightText` | string | empty | Empty means `© <year> <siteTitle>`. |

### Social Media

`socialFacebook`, `socialInstagram`, `socialTwitter`, `socialYoutube`,
`socialLinkedin`, `socialThreads`, `socialTiktok`, `socialWhatsApp`,
`socialTelegram` (all strings, empty by default).

Only complete `https://` URLs are accepted. Other schemes (`javascript:`,
`data:`, `http:`, `ftp:`) and relative values are rejected on save and skipped
again on output.

### Homepage

| Key | Type | Default | Notes |
| --- | --- | --- | --- |
| `showRecentItems` | bool | `true` | When off, the recent items query is not executed. |
| `recentItems` | int | Config default | 1–50. |
| `showCollections` | bool | `true` | When off, the collections query is not executed. |
| `showSearchForm` | bool | `true` | |

### SEO

| Key | Type | Default | Notes |
| --- | --- | --- | --- |
| `ogImage` | string | empty | Relative path of the uploaded Open Graph image. Empty means the theme's `og-default.png`. |
| `allowIndexing` | bool | `true` | When off, pages get `<meta name="robots" content="noindex, nofollow">`. |

### Analytics & Tracking

| Key | Type | Default | Notes |
| --- | --- | --- | --- |
| `trackingCode` | string | empty | HTML snippet printed inside `<head>`. See [Tracking code](#tracking-code). |

---

## Permissions

The settings page is split into groups. A user only sees, and can only save,
the groups they are allowed to manage. Permissions are checked by the route
filter **and** again in `SettingsController::save()`.

| Group | Permission | Default groups |
| --- | --- | --- |
| General, Footer, Social Media, Homepage, SEO | `settings.general` | superadmin, admin |
| Users & Registration | `settings.registration` | superadmin, admin |
| Analytics & Tracking | `settings.analytics` | superadmin only |

Each group is saved by its own form, so a user without `settings.analytics`
can never overwrite or clear the tracking code by saving another tab.

---

## Routing

| Route name | Method | URI | Filter |
| --- | --- | --- | --- |
| `dashboard.settings.index` | GET | `/dash/settings` | `auth`, `permission:settings.general,settings.registration,settings.analytics` |
| `dashboard.settings.save` | POST | `/dash/settings/{group}` | Same as above. The permission of the group is checked again in the controller. |

`{group}` is one of `general`, `registration`, `footer`, `social`, `homepage`,
`seo` or `analytics`. Any other value returns a 404.

Generate URLs from the route names:

```php
url_to('dashboard.settings.index');
url_to('dashboard.settings.save', 'general');
```

After saving, the controller redirects to the settings page with a `#group`
fragment so the tab that was saved opens again. `redirect()->route()` cannot
carry a fragment, so the URL is built from the named route:
`redirect()->to(url_to('dashboard.settings.index') . '#general')`.

Public registration is guarded separately: the `registration` filter alias
(`App\Filters\RegistrationFilter`) runs before the Shield `register` URI. See
[Public registration](#public-registration).

---

## Controller contract

`App\Controllers\Dashboard\SettingsController`

### `index()`

Renders `dashboard/settings/index` with the groups the current user may manage
and the current values of those groups only. Values of groups the user cannot
manage are never sent to the view. See [View variables](#view-variables).

### `save(string $group)`

1. Unknown `$group` → `PageNotFoundException` (404).
2. The user lacks the permission of the group → redirect back with the flash
   message `error`. Nothing is saved.
3. A `reset_asset` field in the request restores one asset to the theme default
   (see [Uploaded assets](#uploaded-assets)). It is handled before any other
   field and only accepts `siteLogo` and `siteFavicon` in `general`, and
   `ogImage` in `seo`.
4. Otherwise the group is validated, uploaded files are processed, and the
   values are saved one by one with `setting()->set('Site.<key>', ...)`.
   Files are processed before anything is saved, so a rejected upload saves
   nothing.
5. Success → redirect to the settings page with the flash message `success`.
   Failure → redirect with the old input and the flash array `errors`.

Fields per group:

| Group | Fields |
| --- | --- |
| `general` | `siteTitle` (required, 3–100), `siteTagline` (≤ 255), `siteDesc` (≤ 500), `contactEmail` (valid email, ≤ 254); files `siteLogo`, `siteFavicon` |
| `registration` | `enableRegistration` (checkbox) |
| `footer` | `footerInfo` (≤ 2000), `copyrightText` (≤ 255) |
| `social` | the nine `social*` fields (`https://` URL, ≤ 500) |
| `homepage` | `showRecentItems`, `showCollections`, `showSearchForm` (checkboxes), `recentItems` (required, 1–50) |
| `seo` | `allowIndexing` (checkbox); file `ogImage` |
| `analytics` | `trackingCode` (≤ 10,000, no `<html>`, `<head>`, `<body>` or PHP tags) |

Form rules:

- A checkbox sends `1` when checked. A missing checkbox means `false`.
- Forms with file inputs use `enctype="multipart/form-data"`.
- Every form includes `csrf_field()` and a hidden `_group` field. The view uses
  `_group` to restore checkbox state after a failed validation.

---

## View variables

View: `dashboard/settings/index`

The view receives `$title`, `$subtitle`, `$groups`, `$values` and `$assets`. The
structure of each variable is defined in
[Dashboard View Variables](development/dashboard-view-variables.md#settings-variables)
and the controller side in
[Dashboard Controller Contracts](development/dashboard-controller-contracts.md#settings-module).

Rules for the view:

- Escape every value with `esc()`. The view helper `$val()` does this and
  prefers the old input after a failed submit.
- The preview of `siteFavicon` is the generated 32 × 32 icon, or the theme's
  `favicon.png` when no custom favicon exists.
- Show the "Restore theme default" button only when `custom` is `true`.

---

## Uploaded assets

All uploads are handled by `App\Libraries\SiteAssetManager` and stored under
`public/uploads/site/`, never inside a theme directory and never on a storage
disk (`local` or `s3`). A setting only ever
holds a path relative to `public/` (for example
`uploads/site/logo-ab12cd34.png`), never an absolute filesystem path or a URL.

Every upload is validated by its real content (`getimagesize()` and `finfo`),
not by extension alone. The file name must be safe, the extension must match
the detected format, and images above 12 megapixels are refused. Accepted
images are re-encoded with GD, which removes metadata and any embedded payload.
Files get random names, and the previous file is deleted when replaced.

| Asset | Formats | Max size | Processing |
| --- | --- | --- | --- |
| Logo | JPG, PNG, WebP | 2 MB | Fitted inside **300 × 128 px** with the aspect ratio kept. No crop, no distortion, never upscaled. A square logo becomes at most 128 × 128. Stored as `uploads/site/logo-<hash>.<ext>`. |
| Favicon | JPG, PNG, WebP | 2 MB | Source must be at least 192 × 192 px (512 × 512 px, square, recommended). The set below is generated automatically. |
| Open Graph image | JPG, PNG | 5 MB | At least 600 × 315 px and an aspect ratio of about 1.91:1 (1.72–2.10). Images wider than 1200 px are scaled down to 1200 px wide. Recommended size is 1200 × 630 px. Stored as `uploads/site/og-<hash>.<ext>`. |

Generated favicon set, in `public/uploads/site/favicon/`:

- `source-<hash>.png` (kept source, at most 1024 px)
- `favicon.ico` (16, 32 and 48 px)
- `favicon-16x16.png`, `favicon-32x32.png`
- `apple-touch-icon.png` (180 × 180, white background because iOS ignores alpha)
- `android-chrome-192x192.png`, `android-chrome-512x512.png`
- `site.webmanifest` (lists the two Android icons)

A non-square favicon source is fitted inside a square canvas with transparent
padding, never cropped. The whole set is built in a temporary directory and
swapped in, so a failed upload keeps the previous set.

**Restore theme default.** Each asset has a "Restore theme default" button. It
removes the stored value (`setting()->forget()`), so `Config\Site` applies again,
and deletes the uploaded file(s).

---

## How assets are resolved

`SiteAssetManager::url()` returns, in this order:

1. The custom upload, when the stored value matches the strict managed-path
   pattern **and** the file exists. The URL gets `?v=<filemtime>` for cache busting.
2. The active theme's default file in `public/themes/<active>/`.
3. The same file in the `default` theme.

Default files looked up inside a theme:

| Asset | Files (first match wins) |
| --- | --- |
| Logo | `images/logo.webp`, `images/logo.png` |
| Open Graph image | `images/og-default.png` |
| Favicon | `images/favicon.png` |

Anything that is not a valid managed path is ignored and the theme default is
used. That includes old values such as `https://example.com/logo.png` or
`/dashboard/images/logo.png`, and any value containing `..`.

Theme assets live in `app/Views/themes/<slug>/assets/` and are published to
`public/themes/<slug>/` when the theme is activated. To ship default site
images, put them in `assets/images/` and re-activate the theme.

All URLs are built with `base_url()`, so root and subdirectory installations
both work.

---

## Theme integration

A theme (default or third-party) shows these settings through the `site_*`
helpers. `theme_helper.php` loads them automatically.

- Helper reference and examples:
  [Theme Functions](themes/theme-functions.md#site-settings-helpers)
- Step-by-step integration and checklist:
  [Creating Your First Theme](themes/creating-theme.md#site-settings-integration)

### Homepage variables

`HomeController` passes these to the `home` view:

| Variable | Type | Meaning |
| --- | --- | --- |
| `$showCollections` | bool | Render the collections section. |
| `$showRecentItems` | bool | Render the recent items section. |
| `$showSearchForm` | bool | Render the search form. |
| `$collections` | array | Empty when `$showCollections` is `false`. |
| `$recentItems` | array | Empty when `$showRecentItems` is `false`. |

Use `$showCollections ?? true` (and the same for the other flags) so the theme
keeps working if a variable is missing. A theme that ignores the flags will not
break; it only shows its "nothing available" message for a disabled section.

### `$seo` variable

Controllers may pass `seo` to a view. All keys are optional and are given to
`site_head_tags()`.

| Key | Values | Default |
| --- | --- | --- |
| `title` | string | Site title |
| `image` | absolute URL | `site_og_image_url()` |
| `type` | `website`, `article` | `website` |
| `card` | `summary`, `summary_large_image` | `summary_large_image` |

Unknown `type` and `card` values are replaced by the default.

---

## Open Graph image priority

| Page | Priority |
| --- | --- |
| Homepage | Site OG image → theme `og-default.png` |
| Item | Item OG rendition (not implemented yet) → item thumbnail → Site OG image → theme default |
| Collection | Representative image of the collection (not available yet) → Site OG image → theme default |

Privacy rules:

- `site_item_og()` must only be called after the item passed the public checks
  (published item in a public collection). Private and draft items return 404
  and expose no metadata.
- An item thumbnail is used only when the file really exists in
  `public/uploads/thumbnails/` (the same URL pattern as the item cards). Nothing
  else is exposed.
- Original files are never made public for Open Graph. They follow the Media
  Library access rules.
- The stored thumbnail name is reduced with `basename()` before use.

Collections currently have no image field, so `CollectionController` does not
pass `seo.image` and the Site OG image is used. When a representative image
exists, pass `'seo' => ['image' => $url]` from the controller.

---

## Public registration

`Site.enableRegistration` controls public registration.

- `App\Filters\RegistrationFilter` runs on the `register` URI, so both the page
  (GET) and the submission (POST) are covered.
- When registration is off, the request is redirected to `/login` with the
  message "Registration is currently closed."
- On save, `Auth.allowRegistration` is kept in sync because Shield's own views
  use it, for example to hide the "Register" link on the login page, and
  Shield's `RegisterController` refuses registrations when it is `false`.
- Creating accounts from the Dashboard (Users → Create) does not use Shield's
  register routes and is not affected.
- New users join the `user` group (`AuthGroups::$defaultGroup`).

The default is `true`, so existing installations keep their current behaviour.

---

## Tracking code

The tracking code is an HTML snippet that runs in every visitor's browser, so
it is treated as high-trust input:

- Only users with `settings.analytics` (superadmin by default) can see or change it.
- It is shown HTML-escaped inside a textarea in the Dashboard.
- It is limited to 10,000 characters.
- A snippet containing `<html>`, `<head>`, `<body>` or PHP tags (`<?`) is rejected
  on save and is never printed. `site_tracking_code()` checks again on output.
- It is printed once, raw, at the end of `<head>`, and only by the theme's head
  partial. It is not printed in the Dashboard.
- Each change is written to the log (notice level) with the user id.

Only paste code from providers you trust.

---

## Installation and upgrade

- **No new table or migration.** Values live in the existing Settings storage.
- **Fresh installation.** Nothing is seeded. Every key falls back to `Config\Site`.
- **Upgrade.** Saved values are never overwritten. Only keys that were never
  saved pick up the new defaults. An existing `Site.recentItems` is kept.
- **Old asset values.** URL-style values for `siteLogo` and `siteFavicon` from
  earlier versions are ignored and the theme default is used until a new file is
  uploaded.
- **Shield permissions** come from `Config\AuthGroups`. The new
  `settings.analytics` permission is granted to superadmin by the matrix.
- **Writable directory.** `public/uploads/site/` must be writable by the PHP
  user (for example the PHP-FPM user), and must survive deployments. Do not
  delete it when syncing a new release.
- **Backups.** `public/uploads/site/` holds master files. Unlike
  `public/uploads/thumbnails/`, it cannot be rebuilt by a command, so include it
  in every backup. See [Deployment](deployment.md) and
  [Backup and Restore](backup-restore.md).
- **Requirements.** PHP GD with PNG, JPEG and WebP support, and the `fileinfo`
  extension. Without GD, uploads are refused with "Image processing requires the
  PHP GD extension." and the site keeps using the theme's default images. A WebP
  upload also needs WebP support in GD. Everything else keeps working.

---

## Tests

```bash
vendor/bin/phpunit tests/app/Libraries/SiteAssetManagerTest.php
vendor/bin/phpunit tests/app/Helpers/SiteHelperTest.php
vendor/bin/phpunit tests/app/Filters/RegistrationFilterTest.php
vendor/bin/phpunit tests/app/Config/SiteSettingsConfigTest.php
```

| File | Covers |
| --- | --- |
| `SiteAssetManagerTest` | Logo resize (horizontal, square, vertical, small, at the limit), formats, MIME and extension checks, size limit, unsafe names, OG image sizes and ratio, favicon set and ICO structure, padding without crop, replacement and failure handling, safe removal, asset resolving and fallbacks. |
| `SiteHelperTest` | Social link filtering, tracking code safety, copyright and footer, head tags and escaping, item Open Graph selection and privacy. |
| `RegistrationFilterTest` | Filter behaviour for open and closed registration and its registration for the `register` URI. |
| `SiteSettingsConfigTest` | `Config\Site` defaults, stored values versus defaults, permission matrix, default group, validation rules for social URLs and `recentItems`. |

The asset and helper tests run against a temporary directory and never write to `public/`.

The controller flows need a logged-in user and are checked manually:

1. A user without `settings.analytics` cannot see the Analytics tab or save it.
2. Saving another tab does not clear the tracking code.
3. Invalid social URLs, `recentItems` outside 1–50 and unsafe tracking code are rejected.
4. Uploading, replacing and restoring the logo, favicon and Open Graph image.
5. Root and subdirectory installations (`app.baseURL` with a subpath).
6. Draft or private items return 404 and print no `og:` tags.
7. Fresh installation and upgrade from existing settings.

---

## Limitations and out of scope

- Item-specific Open Graph renditions belong to the Media Library, not to Site Settings.
- Collections have no representative image yet.
- SVG logos and favicons are not accepted. They need sanitising first.
- `allowIndexing` only affects the robots meta tag, not downloadable files.
- `/favicon.ico` at the site root is not generated. Browsers use the `<link>` tags.
- Not covered by this feature: SMTP and email, Media Library and storage,
  maintenance, cache and backup, security and session settings, public user
  profiles, email activation settings, the default group setting and a generic
  asset manager.

---

## Related documentation

- [Storage and File Management](storage.md)
- [Deployment and Production Configuration](deployment.md)
- [Installation Guide](instalation.md)
- [Backup and Restore Procedure](backup-restore.md)
- [Creating Your First Theme](themes/creating-theme.md)
- [Theme Functions](themes/theme-functions.md)
- [Routing Conventions](development/routing-conventions.md)
- [Dashboard Controller Contracts](development/dashboard-controller-contracts.md)
- [Dashboard View Variables](development/dashboard-view-variables.md)
- [Coding Standards](development/coding-standards.md)
- [Authorization](architecture/authorization.md)
