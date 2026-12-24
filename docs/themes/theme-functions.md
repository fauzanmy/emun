# Theme Functions

Emun provides a small set of theme-specific helper functions for resolving theme views and generating theme asset URLs.

Theme templates can also use native CodeIgniter 4 functions and the application's existing Settings and Shield integrations.

This guide explains which functions are available and how to use them.

---

## 1. Emun Theme Helpers

Emun currently provides two theme-specific helper functions:

| Function | Purpose |
|---|---|
| `theme_view()` | Resolve a view path inside the active theme |
| `theme_asset()` | Generate a URL for an active theme asset |

These functions are defined in:

```text
app/Helpers/theme_helper.php
```

The theme helper is loaded by the frontend controllers before rendering their views. It also loads the Site Settings helpers (`site_*`), described in [Site Settings helpers](#site-settings-helpers).

### `theme_view()`

Resolves a template path inside the currently active theme.

**Signature:**

```php
theme_view(string $template): string
```

**Parameter:**

| Parameter | Type | Description |
|---|---|---|
| `$template` | `string` | Template path relative to the active theme directory, without the `.php` extension |

**Example:**

```php
<?= $this->extend(theme_view('layout')) ?>
```

Including a partial:

```php
<?= $this->include(theme_view('partials/header')) ?>
```

The active theme is determined by the `Emun.theme` setting. If that setting is empty, Emun uses the theme configured in `Config\Emun`.

#### View Resolution

The current implementation checks:

1. The requested template inside the active theme.
2. The active theme's `layout.php`.

For example, when the active theme is `academic`:

```php
theme_view('home');
```

First checks:

```text
app/Views/themes/academic/home.php
```

If the requested file does not exist, it checks:

```text
app/Views/themes/academic/layout.php
```

If neither file exists, Emun throws a `RuntimeException`.

**Important:** The current implementation does not fall back to the corresponding template in the `default` theme. The `layout.php` fallback is not a substitute for a missing content template.

Theme developers should provide the required templates for the pages they intend to support.

---

### `theme_asset()`

Generates a public URL for an asset belonging to the active theme.

**Signature:**

```php
theme_asset(string $path): string
```

**Parameter:**

| Parameter | Type | Description |
|---|---|---|
| `$path` | `string` | Asset path relative to the theme's published directory |

**Example:**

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
    alt="Logo"
>
```

If the active theme is `academic`, the generated URL uses:

```text
/themes/academic/
```

For example:

```text
/themes/academic/css/style.css
```

The helper generates the URL using CodeIgniter's `base_url()` function.

**Important:** `theme_asset()` generates a URL; it does not publish, copy, or verify the asset file. Theme assets must be published by Emun's theme activation process before they can be accessed publicly.

See [Asset Publishing](asset-publishing.md) for more information.

---

## 2. CodeIgniter 4 Native Helpers

Theme templates can use CodeIgniter 4's native helper functions.

These are framework functions, not Emun-specific theme helpers.

### `esc()`

Escapes dynamic values before displaying them in HTML.

```php
<h1><?= esc($item['title']) ?></h1>

<p><?= esc($collection['name']) ?></p>
```

Always escape dynamic text output to prevent unsafe HTML from being rendered.

### `url_to()`

Generates an absolute URL for a named application route.

Use this function for navigation links, item links, and form actions.

**Examples:**

Homepage:

```php
<a href="<?= url_to('emun.home') ?>">
    Home
</a>
```

Collection:

```php
<a href="<?= url_to(
    'emun.collections.show',
    $collection['slug']
) ?>">
    <?= esc($collection['name']) ?>
</a>
```

Item:

```php
<a href="<?= url_to(
    'emun.items.show',
    $item['slug'] ?: $item['ulid']
) ?>">
    <?= esc($item['title']) ?>
</a>
```

Search form:

```php
<form action="<?= url_to('emun.search') ?>" method="get">
    ...
</form>
```

### `base_url()`

Generates a URL relative to the application's configured base URL.

Use it for public assets that do not belong to the active theme.

```php
<link
    rel="stylesheet"
    href="<?= base_url('assets/css/custom.css') ?>"
>
```

For assets inside a theme, prefer `theme_asset()`.

---

## 3. Settings Helper

Emun uses the Settings package to retrieve application settings.

The `setting()` function is available in theme templates.

**Example:**

```php
<h1><?= esc(setting('Site.siteTitle')) ?></h1>

<p><?= esc(setting('Site.siteTagline')) ?></p>

<p><?= esc(setting('Site.siteDesc')) ?></p>
```

Common settings used by the default theme:

| Setting | Description |
|---|---|
| `Site.siteTitle` | Application title |
| `Site.siteTagline` | Application tagline |
| `Site.siteDesc` | Application description |
| `Emun.theme` | Active theme identifier |

Use `setting()` when a template needs to display application settings.

For example, the default theme uses these settings in its header and footer.

### Site Settings helpers

Settings that need processing (the logo, favicon, social links, tracking code, and Open Graph tags) are exposed through helpers defined in `app/Helpers/site_helper.php`. `theme_helper.php` loads this file, so these functions are available in any template rendered after `helper('theme')`.

| Function | Returns |
|---|---|
| `site_head_tags(array $seo = [])` | Favicon links, web manifest, meta description, robots, Open Graph, and Twitter card tags. The output is escaped and ready to print. |
| `site_tracking_code()` | The administrator's tracking snippet, to be printed **unescaped** inside `<head>`. Returns an empty string when it is unset or unsafe. |
| `site_logo_url()` | Logo URL: the uploaded logo, otherwise the theme's default logo. |
| `site_has_custom_logo()` | `true` when an uploaded logo is in use. |
| `site_og_image_url()` | Site-level Open Graph image URL. |
| `site_copyright()` | Copyright line as plain text. Escape it with `esc()`. |
| `site_footer_info()` | Footer information as plain text. Escape it with `esc()`. |
| `site_social_links()` | `list<array{key, label, url}>` of valid `https://` links. |
| `site_item_og(array $item, ?array $thumbnail)` | `array{image, card, type}` for a public item page. Call it only after the item passed the public visibility checks. Uses the `large` variant of a public thumbnail, otherwise the site Open Graph image. |
| `site_thumbnail_url(?array $thumbnail, string $variant = 'small')` | URL of a thumbnail variant (`small`, `medium`, `large`). Returns `''` for `null`, for a thumbnail that is not public, or on any storage error. Does no storage I/O. |
| `site_thumbnail_srcset(?array $thumbnail)` | `srcset` value with one candidate per variant width, or `''`. |
| `site_thumbnail_dimension(?array $thumbnail, string $dimension, string $variant = 'small')` | Intrinsic `width` or `height` of a variant, or `''`. |
| `site_assets()` | The shared `SiteAssetManager` instance. |

Unlike `theme_asset()`, the logo, favicon, and Open Graph helpers check which file exists. They use the uploaded file first, then the active theme's file, and finally the `default` theme's file, which exists only while `default` is the active theme. A theme must ship its own default images. See [Site Settings Images](theme-assets.md#site-settings-images).

Print `site_head_tags()` and `site_tracking_code()` inside `<head>`. Do not hardcode favicon, Open Graph, or analytics markup.

Footer example:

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

Logo example (keeps the theme's own logo as the default):

```php
<?php if (site_has_custom_logo()) : ?>
    <img src="<?= esc(site_logo_url()) ?>" alt="<?= esc(setting('Site.siteTitle')) ?>">
<?php else : ?>
    <!-- The theme's own logo -->
<?php endif ?>
```

See [Site Settings](../site-settings.md) for how each value is configured.

---

## 4. Authentication Helper

Emun uses CodeIgniter Shield for authentication.

In public theme templates, use `emun_logged_in()` and `emun_user()`. They give the same answer as `auth()->loggedIn()` and `auth()->user()`, but they never start a session for a guest. A guest page that starts a session sends a cookie, and Emun does not cache it in the guest page cache.

### Check authentication

```php
<?php if (emun_logged_in()) : ?>

    <a href="<?= url_to('logout') ?>">
        Logout
    </a>

<?php else : ?>

    <a href="<?= url_to('login') ?>">
        Login
    </a>

<?php endif ?>
```

### Check user group

```php
<?php if (emun_user()?->inGroup('admin')) : ?>

    <a href="<?= url_to('dashboard') ?>">
        Dashboard
    </a>

<?php endif ?>
```

Use authentication checks to control the visibility of navigation elements.

**Important:** Hiding a link in a theme is not access control. Protected application routes must continue to enforce their own authentication and authorization filters.

---

## 5. CodeIgniter View Renderer

Theme templates use CodeIgniter 4's native View Renderer.

These are renderer methods, not standalone helper functions.

### `extend()`

Specifies the layout that the current template extends.

```php
<?= $this->extend(theme_view('layout')) ?>
```

### `section()`

Starts a named section in the layout.

```php
<?= $this->section('content') ?>

<h1>Welcome</h1>

<?= $this->endSection() ?>
```

### `endSection()`

Ends the current section.

### `renderSection()`

Renders a section defined by an extending template.

Inside `layout.php`:

```php
<main>
    <?= $this->renderSection('content') ?>
</main>
```

### `include()`

Includes another view file.

```php
<?= $this->include(theme_view('partials/header')) ?>
```

Example layout:

```php
<!DOCTYPE html>
<html lang="en">

<head>
    <?= $this->include(theme_view('partials/head')) ?>
</head>

<body>

    <?= $this->include(theme_view('partials/header')) ?>

    <main>
        <?= $this->renderSection('content') ?>
    </main>

    <?= $this->include(theme_view('partials/footer')) ?>

</body>
</html>
```

See [Template Partials](template-partials.md) for more examples.

---

## 6. Pagination

Search templates receive a CodeIgniter Pager instance through the `$pager` variable.

Render pagination links with:

```php
<?= $pager->links() ?>
```

The Pager instance is supplied by the search controller. Theme developers do not need to create a new Pager instance.

---

## 7. Available Public Route Names

Use `url_to()` with Emun's named public routes.

| Route name | Purpose |
|---|---|
| `emun.home` | Repository homepage |
| `emun.collections.show` | Collection page |
| `emun.items.show` | Item detail page |
| `emun.download` | Download an item file |
| `emun.items.pdf` | Show an item PDF inline (slug, file ID, file name ending in `.pdf`) |
| `emun.search` | Search page |

Authentication routes are provided by CodeIgniter Shield, including:

- `login`
- `logout`

The dashboard route used by the default theme is:

- `dashboard`

Use the route names rather than hardcoding application URLs.

---

## 8. Helper Reference

| Function or method | Source | Purpose |
|---|---|---|
| `theme_view()` | Emun | Resolve active theme views |
| `theme_asset()` | Emun | Generate active theme asset URLs |
| `site_head_tags()` | Emun (Site Settings) | Print favicon, SEO, and Open Graph tags |
| `site_tracking_code()` | Emun (Site Settings) | Print the tracking snippet (unescaped, inside `<head>`) |
| `site_logo_url()`, `site_has_custom_logo()` | Emun (Site Settings) | Resolve the logo |
| `site_og_image_url()`, `site_item_og()` | Emun (Site Settings) | Resolve Open Graph images |
| `site_copyright()`, `site_footer_info()`, `site_social_links()` | Emun (Site Settings) | Footer text and social links |
| `esc()` | CodeIgniter 4 | Escape output |
| `url_to()` | CodeIgniter 4 | Generate named route URLs |
| `base_url()` | CodeIgniter 4 | Generate application asset URLs |
| `setting()` | Settings package | Retrieve application settings |
| `emun_logged_in()`, `emun_user()` | Emun | Authentication state and user, without starting a guest session |
| `auth()` | CodeIgniter Shield | Full authentication API (starts a session) |
| `$this->extend()` | CodeIgniter View Renderer | Extend a layout |
| `$this->section()` | CodeIgniter View Renderer | Start a section |
| `$this->endSection()` | CodeIgniter View Renderer | End a section |
| `$this->renderSection()` | CodeIgniter View Renderer | Render a section |
| `$this->include()` | CodeIgniter View Renderer | Include a partial |
| `$pager->links()` | CodeIgniter Pager | Render pagination links |

---

## Guidelines

- Use `theme_view()` when resolving theme templates and partials.
- Use `theme_asset()` for assets belonging to the active theme.
- Use `url_to()` for named application routes.
- Use `base_url()` for other public application assets.
- Use `esc()` when displaying dynamic text.
- Use `setting()` to retrieve application settings.
- Use the `site_*` helpers for the logo, favicon, social links, tracking code, and Open Graph tags instead of reading and formatting those settings yourself.
- Print only `site_tracking_code()` without `esc()`. Escape every other dynamic value.
- Use `emun_logged_in()` and `emun_user()` when the presentation needs authentication information. Avoid `auth()` and `session()` in public templates: they start a session and keep the page out of the guest page cache.
- Use CodeIgniter's native View Renderer for layouts, sections, and partials.
- Do not query the database directly from theme templates.
- Do not create duplicate helper functions when an existing framework or Emun function already provides the required functionality.

Emun intentionally keeps its theme API small. Theme developers can build templates using ordinary PHP and the existing CodeIgniter 4 functionality.