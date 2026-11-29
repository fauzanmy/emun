# Theme Partials

This document describes the partial templates of the default Emun theme, how the layout includes them, and which data and helpers they use.

The default partials are examples. A custom theme can use the same structure or its own.

## Overview

Theme partials are reusable view files stored in the theme's `partials/` directory.

The default theme contains:

```text
partials/
├── head.php
├── header.php
├── footer.php
└── home/
    └── recent-items.php
```

| Partial | Included by | Purpose |
|---|---|---|
| `head.php` | `layout.php` | Document metadata, title, styles, scripts, and Site Settings tags |
| `header.php` | `layout.php` | Site branding, theme toggle, and account links |
| `footer.php` | `layout.php` | Footer information, social links, and copyright |
| `home/recent-items.php` | `home.php` | The "Recent Items" section of the homepage |

Navigation actions (dashboard, login, logout) are part of `header.php`. The default theme has no separate menu partial.

## Layout Integration

`layout.php` builds the page structure and includes the shared partials. A simplified version:

```php
<!DOCTYPE html>
<html lang="en">
<head>
    <?= $this->include(theme_view('partials/head')) ?>
</head>
<body>

    <!-- SVG symbols used by the header (sun and moon icons) -->

    <?= $this->include(theme_view('partials/header')) ?>

    <div class="site-wrapper">

        <?= $this->renderSection('content') ?>

        <?= $this->include(theme_view('partials/footer')) ?>

    </div>

</body>
</html>
```

The layout defines the sections that page templates can fill:

| Section | Required | Rendered in | Purpose |
|---|---|---|---|
| `content` | Yes | Body, inside `.site-wrapper` | The page content |
| `styles` | No | `<head>` (from `head.php`) | Page-specific stylesheets, for example `home.css` on the homepage |

A page template extends the layout and fills its sections:

```php
<?= $this->extend(theme_view('layout')) ?>

<?= $this->section('styles') ?>
<link rel="stylesheet" href="<?= theme_asset('css/home.css') ?>">
<?= $this->endSection() ?>

<?= $this->section('content') ?>
    ...
<?= $this->endSection() ?>
```

Partials included with `$this->include()` receive the same view data as the template that includes them, so `$pageTitle`, `$seo`, and the other controller variables are available inside every partial. See [Template Variables](template-variables.md).

Use `theme_view()` to resolve partial paths inside the active theme.

## Data and Helpers Used by the Default Partials

| Partial | Variables | Settings and helpers |
|---|---|---|
| `head.php` | `$pageTitle`, `$seo` | `Site.siteTitle`, `Site.siteTagline`, `site_head_tags()`, `site_tracking_code()`, `theme_asset()` |
| `header.php` | None | `Site.siteTitle`, `site_has_custom_logo()`, `site_logo_url()`, `auth()`, `url_to()`, `theme_asset()` |
| `footer.php` | None | `site_footer_info()`, `site_social_links()`, `site_copyright()` |
| `home/recent-items.php` | `$recentItems` | `url_to()`, `theme_asset()`, `base_url()` |

The `site_*` helpers are described in [Theme Functions](theme-functions.md#site-settings-helpers).

## head.php

**Purpose:** Prints everything inside the document `<head>`.

The default implementation, in order:

1. Character encoding and responsive viewport.
2. An inline script that sets `data-theme="dark"` or `data-theme="light"` on `<html>`, using the `theme` value in `localStorage` or the visitor's color scheme preference.
3. The document `<title>`.
4. The inlined critical CSS, when the file exists.
5. The `styles` section from the page template.
6. The theme's JavaScript module.
7. The main stylesheet, preloaded and switched to a stylesheet when loaded, with a `<noscript>` fallback.
8. The Site Settings tags and the tracking code.

### Variables and Settings

| Name | Description |
|---|---|
| `$pageTitle` | Optional page title. Treated as an empty string when it is missing or `null`. |
| `$seo` | Optional array of extra SEO data. Treated as an empty array when it is missing. See [Template Variables](template-variables.md#seo). |
| `Site.siteTitle` | Site title. Falls back to `Emun Repository` when the setting is `null`. |
| `Site.siteTagline` | Site tagline. Falls back to an empty string when the setting is `null`. |

### Document Title

The title is built with this priority:

1. `$pageTitle` is not empty: `Page Title - Site Title`.
2. Otherwise, the tagline is not empty: `Site Tagline - Site Title`.
3. Otherwise: `Site Title`.

All title values are escaped with `esc()`.

### Site Settings Tags

The favicon, meta description, robots, Open Graph, and Twitter card tags come from Site Settings. Do not hardcode a favicon link such as `/favicon.ico`.

```php
<?= site_head_tags(['title' => $pageTitle !== '' ? $pageTitle : $siteTitle] + $seo) ?>

<?= site_tracking_code() ?>
```

`site_head_tags()` prints escaped markup. `site_tracking_code()` prints the administrator's analytics snippet **unescaped**, by design. Only users with the `settings.analytics` permission can change it, and the helper refuses snippets that contain `<html>`, `<head>`, `<body>`, or PHP tags.

### Asset References

Stylesheets and scripts are referenced with `theme_asset()`:

```php
<script type="module" src="<?= theme_asset('js/main-module.js') ?>"></script>

<link rel="preload" href="<?= theme_asset('css/style.css') ?>" as="style"
      onload="this.onload=null;this.rel='stylesheet'">
<noscript>
    <link rel="stylesheet" href="<?= theme_asset('css/style.css') ?>">
</noscript>
```

The critical CSS is read from the published theme directory and printed inline when the file exists:

```php
$criticalCssPath = FCPATH . 'themes/default/css/critical.css';
```

The path contains the slug of the default theme. A custom theme must use its own slug, or skip inlining.

## header.php

**Purpose:** Displays the site branding and the account actions.

The default implementation contains:

- The logo and the site title, both linking to the homepage.
- A button to switch between light and dark mode.
- A link to the Dashboard, for users who may access it.
- A login or logout link.

### Branding

The site title comes from `Site.siteTitle` and is escaped with `esc()`.

The logo is the image uploaded in **Dashboard → Settings**. When no logo was uploaded, the theme keeps its own inline SVG logo:

```php
<?php if (site_has_custom_logo()) : ?>
    <img src="<?= esc(site_logo_url()) ?>" alt="">
<?php else : ?>
    <!-- The theme's own logo -->
<?php endif ?>
```

### Account Actions

The header uses CodeIgniter Shield:

```php
auth()->user()?->can('dashboard.access')
```

The Dashboard link is shown to any signed-in user who has the `dashboard.access` permission. It is not tied to a specific group.

```php
auth()->loggedIn()
```

A logged-in visitor sees the logout link. Other visitors see the login link.

Hiding a link is not access control. The Dashboard routes enforce their own authentication and permission filters.

### Named Routes

| Route name | Purpose |
|---|---|
| `emun.home` | Site homepage |
| `dashboard` | Dashboard |
| `logout` | Sign out |
| `login` | Sign in |

Use `url_to()` to generate these URLs.

### Icons

The Dashboard, logout, and login icons come from the theme's SVG sprite:

```php
<use href="<?= theme_asset('icons/sprite.svg#speedometer') ?>"></use>
```

The light and dark mode icons (`#sun`, `#moon`) are SVG symbols defined inline in `layout.php`, so the header can reference them as `<use href="#sun">`.

## footer.php

**Purpose:** Displays the footer information, social links, copyright, and page rendering time.

All values come from **Dashboard → Settings**:

```php
<?php $footerInfo = site_footer_info(); ?>

<?php if ($footerInfo !== '') : ?>
    <p><?= nl2br(esc($footerInfo)) ?></p>
<?php endif ?>

<?php foreach (site_social_links() as $link) : ?>
    <a href="<?= esc($link['url']) ?>" target="_blank" rel="noopener noreferrer me">
        <?= esc($link['label']) ?>
    </a>
<?php endforeach ?>

<p><?= esc(site_copyright()) ?></p>
```

| Helper | Returns |
|---|---|
| `site_footer_info()` | Footer information as plain text |
| `site_social_links()` | Valid `https://` social links as `key`, `label`, and `url` |
| `site_copyright()` | The copyright text, or `© <year> <site title>` when none is set |

The default footer prints the footer information and the social links block only when at least one of them is set.

### Rendering Time

```php
<p>Page rendered in {elapsed_time} seconds</p>
```

CodeIgniter's output system replaces the `{elapsed_time}` placeholder with the page execution time.

## home/recent-items.php

**Purpose:** Renders the "Recent Items" section of the homepage.

It is included by `home.php`, and only when the administrator has the section enabled:

```php
<?php if ($showRecentItems ?? true) : ?>
    <?= $this->include(theme_view('partials/home/recent-items')) ?>
<?php endif ?>
```

### Variables

| Variable | Type | Description |
|---|---|---|
| `$recentItems` | `array` | Latest published items from public collections. See [Template Variables](template-variables.md#recentitems). |

When the list is empty, the partial shows "No recent items available."

### Item Cards

Each card contains:

- A link to the item, built from the slug with the ULID as fallback:

  ```php
  url_to('emun.items.show', $item['slug'] ?: $item['ulid'])
  ```

- The item thumbnail, when the item has one. The default theme builds the public thumbnail URL like this:

  ```php
  base_url('uploads/thumbnails/item-' . (int) $item['id'] . '-' . $item['thumbnail']['stored_name'])
  ```

  Public thumbnail copies exist only for published items in public collections. See [Storage](../storage.md).

- An icon from the theme's SVG sprite when there is no thumbnail. The default theme picks the symbol by the lower-case collection name.

- The title, the creator (when present), a link to the collection, and the date the item was added.

## Creating Custom Partials

A theme can organize its own reusable partials inside `partials/`:

```text
your-theme/
├── layout.php
├── home.php
├── page.php
└── partials/
    ├── head.php
    ├── header.php
    ├── footer.php
    └── breadcrumb.php
```

Include a partial with the CodeIgniter View Renderer:

```php
<?= $this->include(theme_view('partials/breadcrumb')) ?>
```

A theme does not have to use the same markup, file names, or visual structure as the default theme. Keep reusable presentation elements separate when it improves readability.

For Site Settings support, a custom theme should at least:

- Print `site_head_tags()` and `site_tracking_code()` inside `<head>`.
- Use `site_has_custom_logo()` and `site_logo_url()` for the logo.
- Use `site_copyright()`, `site_footer_info()`, and `site_social_links()` in the footer.

See [Site Settings Integration](creating-theme.md#site-settings-integration).

## Important Notes

- Partials are PHP views rendered by the CodeIgniter View Renderer.
- Use `theme_view()` to resolve theme template paths.
- Use `esc()` for every dynamic value. The only value printed unescaped is the output of `site_tracking_code()`.
- Use `url_to()` for named routes and `base_url()` for other application URLs.
- Use `theme_asset()` for the theme's own assets. They must be published before they can be served.
- Keep route names and permission checks consistent with what the application actually allows.
- Do not query the database from a partial.

## Related Documentation

- [Creating Your First Theme](creating-theme.md)
- [Template Variables](template-variables.md)
- [Theme Functions](theme-functions.md)
- [Theme Assets](theme-assets.md)
- [Site Settings](../site-settings.md)