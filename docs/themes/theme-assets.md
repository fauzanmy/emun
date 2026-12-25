# Theme Assets

This document explains how Emun theme assets are organized, published, and referenced by theme templates.

## Overview

Emun separates theme source files from publicly accessible assets.

Each theme stores its original assets inside its source directory:

```text
app/Views/themes/<slug>/assets/
```

When a theme is activated, Emun publishes its assets to:

```text
public/themes/<slug>/
```

This allows PHP templates to remain inside the application while CSS, JavaScript, images, fonts, and other static files are served from the public directory.

## Directory Structure

A theme may organize its assets using the following structure:

```text
academic/
├── theme.json
├── layout.php
├── home.php
├── page.php
│
└── assets/
    ├── css/
    │   └── style.css
    ├── js/
    │   └── main.js
    ├── images/
    │   └── logo.png
    └── fonts/
        └── custom-font.woff2
```

The `css`, `js`, `images`, and `fonts` directories are recommended organizational conventions. Emun does not require these specific subdirectories.

## Source and Published Assets

The source and published directories serve different purposes.

| Location | Purpose |
|---|---|
| `app/Views/themes/<slug>/assets/` | Original theme assets. |
| `public/themes/<slug>/` | Publicly accessible copies of the active theme assets. |

For example, a source file:

```text
app/Views/themes/academic/assets/css/style.css
```

is published to:

```text
public/themes/academic/css/style.css
```

The public URL is:

```text
/themes/academic/css/style.css
```

Do not place theme assets directly inside `public/themes/` as the primary source. The source directory is used when Emun publishes the theme assets.

## Publishing Assets

Emun publishes theme assets through the Theme Manager.

When a theme is activated, the following process takes place:

1. Validate the theme slug.
2. Check that the theme directory exists.
3. Validate the theme metadata in `theme.json`.
4. Publish assets if the theme has an `assets/` directory.
5. Save the active theme setting.
6. Remove published assets belonging to inactive themes.

If a theme does not contain an `assets/` directory, the publishing step is skipped.

### Publishing Process

The `ThemeManager::publishAssets()` method performs the following operations:

1. Copies the source assets into a temporary directory.
2. Removes the existing published directory for that theme, if present.
3. Renames the temporary directory to the published directory.

The temporary-directory approach helps prevent an incomplete copy from being left as the published directory if the copy operation fails.

### Published Asset Cleanup

After the selected theme's assets have been published, Emun removes other theme directories under:

```text
public/themes/
```

The active theme's published directory is retained.

This keeps the public asset directory limited to the currently active theme.

Because of this cleanup, the published assets of the `default` theme are available only while `default` is the active theme.

## Loading Theme Assets

Use the `theme_asset()` helper to generate public URLs for theme assets.

### Basic Usage

```php
<link
    rel="stylesheet"
    href="<?= theme_asset('css/style.css') ?>"
>
```

JavaScript:

```php
<script src="<?= theme_asset('js/main.js') ?>"></script>
```

Image:

```php
<img
    src="<?= theme_asset('images/logo.png') ?>"
    alt="Site logo"
>
```

### Generated URLs

For an active theme with the slug `academic`, the helper generates URLs such as:

| Helper | Generated URL |
|---|---|
| `theme_asset('css/style.css')` | `/themes/academic/css/style.css` |
| `theme_asset('js/main.js')` | `/themes/academic/js/main.js` |
| `theme_asset('images/logo.png')` | `/themes/academic/images/logo.png` |
| `theme_asset('fonts/custom-font.woff2')` | `/themes/academic/fonts/custom-font.woff2` |

The generated URL uses the application's configured `baseURL`.

### How theme_asset() Works

The helper:

1. Gets the active theme from `Emun.theme`.
2. Uses the configured default theme if the setting is unavailable.
3. Removes leading slashes from the supplied asset path.
4. Generates the URL using `base_url()`.

Example:

```php
theme_asset('css/style.css');
```

The helper only generates a URL. It does not:

- Copy or publish assets.
- Check whether the requested file exists.
- Create missing directories.
- Verify that the asset is publicly accessible.

Assets must already be published before their generated URLs can be used successfully.

## Site Settings Images

Site Settings lets an administrator upload a logo, favicon, and Open Graph image. These uploads are stored in `public/uploads/site/`, not in a theme, and they stay in place when the active theme changes.

When no image was uploaded, Emun uses the default image shipped with the active theme. Place these files in the theme's `assets/images/` directory:

| File | Used for |
|---|---|
| `images/logo.webp` or `images/logo.png` | Default logo (`.webp` is tried first) |
| `images/og-default.png` | Default Open Graph image |
| `images/favicon.png` | Default favicon |

They are published to `public/themes/<slug>/images/` when the theme is activated.

The `site_*` helpers check which of these files exist. If the active theme lacks one, they try the `default` theme's published file, but that file exists only while `default` is the active theme (see Published Asset Cleanup). A third-party theme should therefore ship all three files; otherwise the corresponding URL points to a missing file.

See [Site Settings](../site-settings.md#how-assets-are-resolved) for the full resolution order.

## Updating Theme Assets

When changing CSS, JavaScript, images, or other theme assets in the source directory, the published copy does not automatically update.

To publish the updated assets, activate the theme again through the Theme Manager.

This runs the asset publishing process again and replaces the existing published directory with the current source assets.

## Themes Without Assets

A theme does not have to include an `assets/` directory.

For example:

```text
minimal/
├── theme.json
├── layout.php
└── home.php
```

Emun can activate this theme without publishing any theme assets.

If the theme requires CSS, JavaScript, images, or fonts, add an `assets/` directory to its source structure.

## Development Guidelines

- Keep original theme assets inside `app/Views/themes/<slug>/assets/`.
- Use `theme_asset()` to generate theme asset URLs.
- Do not hardcode the theme slug in asset URLs.
- Keep CSS, JavaScript, images, and fonts organized in separate directories when appropriate.
- Re-activate the theme through Theme Manager after updating its source assets.
- Do not assume that `theme_asset()` publishes or validates files.
- Avoid placing theme-specific assets directly in the application's general public asset directories.

## Related Documentation

- [Creating Your First Theme](creating-theme.md)
- [Theme Functions](theme-functions.md)
- [Theme Partials](template-partials.md)
- [Site Settings](../site-settings.md)