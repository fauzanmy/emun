# Creating Your First Theme

This guide walks through the process of creating a custom Emun theme, preparing its files, and installing it through the Theme Manager.

By the end of this guide, you will have an installable theme that can be activated on your Emun repository.

## Theme Requirements

A theme package must contain:

```text
theme.json
```

The theme metadata must include:

- `name`
- `version`

A `layout.php` file is also expected for a functional theme layout.

A minimal practical theme structure is:

```text
academic/
├── theme.json
├── layout.php
└── home.php
```

### Optional Assets

Themes can include static assets such as CSS, JavaScript, images, and other files.

The `assets/` directory is optional. A theme does not need it to be detected, installed, or activated.

When a theme includes assets, use the following structure:

```text
academic/
├── assets/
│   ├── css/
│   │   └── style.css
│   ├── js/
│   │   └── main.js
│   └── images/
│       └── favicon.png
├── theme.json
├── layout.php
└── home.php
```

During theme activation, the contents of the theme's `assets/` directory are copied to:

```text
public/themes/academic/
├── css/
│   └── style.css
├── js/
│   └── main.js
└── images/
    └── favicon.png
```

The `assets/` directory itself is not copied. Its contents are published directly under `public/themes/{slug}/`.

The `assets/` directory is optional. Themes without it remain valid and can be detected, installed, and activated normally.

The ZIP installer validates `theme.json` and its required metadata. It does not explicitly validate the existence of `layout.php`.

## Step 1: Create the Theme Directory

Create a theme directory inside:

```text
app/Views/themes/
```

For example:

```text
app/Views/themes/
└── academic/
```

The directory name becomes the theme slug.

In this example:

```text
academic
```

is the theme identifier used by Emun.

Theme slugs may contain letters, numbers, hyphens, and underscores.

## Step 2: Create theme.json

Create:

```text
academic/theme.json
```

Example:

```json
{
    "name": "Academic Theme",
    "version": "1.0.0",
    "author": "Your Name",
    "description": "A clean academic repository theme",
    "homepage": "https://example.com",
    "license": "MIT"
}
```

Only `name` and `version` are required by the current Theme Manager.

The other metadata fields are optional.

## Step 3: Create layout.php

Create:

```text
academic/layout.php
```

The layout provides the common HTML structure used by the theme's page templates.

Example:

```php
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title><?= esc($pageTitle ?? 'Academic Theme') ?></title>
</head>

<body>

    <header>
        <h1>Academic Theme</h1>
    </header>

    <main>
        <?= $this->renderSection('content') ?>
    </main>

    <footer>
        <p>&copy; <?= date('Y') ?> Academic Theme</p>
    </footer>

</body>

</html>
```

The layout uses the CodeIgniter View Renderer.

Page templates can extend it and provide their own `content` section.

## Step 4: Create Page Templates

Emun uses the following public theme templates:

| Template | Purpose | Route |
|---|---|---|
| `home.php` | Repository homepage | `/` |
| `section.php` | Collection page | `/collections/{slug}` |
| `page.php` | Item detail page | `/items/{slug}` |
| `search.php` | Search results | `/search` |

Create the templates your theme needs inside its directory.

### Home Template

Create:

```text
academic/home.php
```

Example:

```php
<?= $this->extend('themes/academic/layout') ?>

<?= $this->section('content') ?>

<h2>Welcome to Academic Theme</h2>

<p>This is the repository homepage.</p>

<?= $this->endSection() ?>
```

### Collection Template

Create:

```text
academic/section.php
```

Example:

```php
<?= $this->extend('themes/academic/layout') ?>

<?= $this->section('content') ?>

<h2>Collection Page</h2>

<?= $this->endSection() ?>
```

### Item Template

Create:

```text
academic/page.php
```

Example:

```php
<?= $this->extend('themes/academic/layout') ?>

<?= $this->section('content') ?>

<h2>Repository Item</h2>

<?= $this->endSection() ?>
```

### Search Template

Create:

```text
academic/search.php
```

Example:

```php
<?= $this->extend('themes/academic/layout') ?>

<?= $this->section('content') ?>

<h2>Search Results</h2>

<?= $this->endSection() ?>
```

These examples demonstrate the template structure. Replace the placeholder content with the actual data and presentation required by each page.

For available variables in each template, see [Template Variables](template-variables.md).

## Step 5: Add Reusable Partials

You may organize reusable view components inside:

```text
academic/partials/
```

For example:

```text
partials/
├── head.php
├── header.php
├── menu.php
└── footer.php
```

Include a partial using the CodeIgniter View Renderer:

```php
<?= $this->include(theme_view('partials/header')) ?>
```

You are free to create additional partials when they improve the organization of your theme.

See [Template Partials](template-partials.md) for details.

## Step 6: Add Theme Assets

Store theme-specific CSS, JavaScript, images, and fonts inside the `assets/` directory.

Example:

```text
academic/assets/
├── css/
│   └── style.css
├── js/
│   └── main.js
├── images/
│   └── logo.png
└── fonts/
```

Use `theme_asset()` to generate public asset URLs:

```php
<link
    rel="stylesheet"
    href="<?= theme_asset('css/style.css') ?>"
>
```

The helper generates the URL using the active theme.

For example:

```text
/themes/academic/css/style.css
```

Theme assets are published to the public directory when the theme is activated through the Theme Manager.

See:

- [Theme Assets](theme-assets.md)
- [Asset Publishing](asset-publishing.md)

## Step 7: Generate Application URLs

Use `url_to()` when generating links and form actions for named application routes.

### Correct

```php
<a href="<?= url_to('emun.home') ?>">
    Home
</a>

<a href="<?= url_to('emun.collections.show', $collection['slug']) ?>">
    <?= esc($collection['name']) ?>
</a>

<a href="<?= url_to('emun.items.show', $item['slug'] ?: $item['ulid']) ?>">
    <?= esc($item['title']) ?>
</a>

<form action="<?= url_to('emun.search') ?>" method="get">
    ...
</form>
```

### Avoid

```php
<a href="<?= route_to('emun.home') ?>">
    Home
</a>
```

`url_to()` generates an absolute URL using the configured application base URL.

For other public assets, use `base_url()`. For theme assets, use `theme_asset()`.

| Purpose | Helper |
|---|---|
| Named application routes | `url_to()` |
| Theme assets | `theme_asset()` |
| Other public assets | `base_url()` |

Do not hardcode domains or application installation paths in theme templates.

For complete routing standards, see [Routing Conventions](../development/routing-conventions.md).

## Step 8: Add a Theme Screenshot

A screenshot is optional but recommended.

Create one of the following files in the theme root:

```text
academic/
├── screenshot.png
```

Supported filenames:

- `screenshot.png`
- `screenshot.jpg`
- `screenshot.jpeg`
- `screenshot.webp`

The Theme Manager uses the screenshot for the theme preview.

## Complete Theme Structure

A practical theme may use the following structure:

```text
academic/
├── theme.json
├── layout.php
├── home.php
├── page.php
├── section.php
├── search.php
├── screenshot.png
│
├── partials/
│   ├── head.php
│   ├── header.php
│   ├── menu.php
│   └── footer.php
│
└── assets/
    ├── css/
    │   └── style.css
    ├── js/
    │   └── main.js
    ├── images/
    └── fonts/
```

Not every file or directory is mandatory. Add only the templates, partials, and assets your theme needs.

## Step 9: Package the Theme

Create a ZIP archive containing the theme directory.

Expected package structure:

```text
academic.zip
└── academic/
    ├── theme.json
    ├── layout.php
    ├── home.php
    └── ...
```

The theme directory must be included at the root of the ZIP package.

## Step 10: Install Through Theme Manager

Sign in to the Emun dashboard and open:

```text
Dashboard
    ↓
Themes
    ↓
Install Theme
```

Upload the theme ZIP package.

The installer:

1. Checks that the uploaded file is a valid ZIP.
2. Locates a theme directory containing `theme.json`.
3. Validates the JSON metadata.
4. Checks the required `name` and `version` fields.
5. Validates the theme slug.
6. Extracts the theme into `app/Views/themes/`.

An installation fails if a theme with the same slug already exists.

After successful installation, the theme appears in the Theme Manager.

## Step 11: Activate the Theme

Open the Theme Manager:

```text
Dashboard
    ↓
Themes
```

Find your installed theme and click **Activate**.

During activation, Emun:

1. Validates the theme slug and installed directory.
2. Validates `theme.json`.
3. Publishes the theme's assets if an `assets/` directory exists.
4. Removes published asset directories belonging to inactive themes.
5. Saves the active theme setting.

The selected theme is then used by the public repository.

## Theme Template Resolution

Emun resolves frontend templates using the active theme.

The `theme_view()` helper first checks whether the requested template exists inside the active theme.

If the requested template does not exist, it checks for the active theme's `layout.php`.

If neither file exists, it throws a `RuntimeException`.

**Important:** Emun does not automatically fall back to the equivalent template inside the `default` theme.

For this reason, implement the public page templates your theme needs and provide a valid layout.

See [Theme Functions](theme-functions.md) for the exact helper behavior.

## Site Settings Integration

Administrators configure the site title, logo, favicon, footer, social links, homepage sections, SEO, and tracking code in **Dashboard → Settings**. A theme shows these values through the `site_*` helpers. A theme that ignores them still works, but those settings will not appear on its pages.

Recommended integration:

1. In `<head>` (usually `partials/head.php`), print the SEO tags and the tracking code. Do not hardcode a favicon link.

   `````php
   <?php
   $pageTitle = trim((string) ($pageTitle ?? ''));
   $seo       = is_array($seo ?? null) ? $seo : [];
   ?>
   <?= site_head_tags(['title' => $pageTitle !== '' ? $pageTitle : setting('Site.siteTitle')] + $seo) ?>
   <?= site_tracking_code() ?>
   `````

2. Show the logo with `site_logo_url()`. `site_has_custom_logo()` tells whether the administrator uploaded one, so a theme can keep its own inline logo as the default.
3. In the footer, use `site_copyright()`, `site_footer_info()`, and `site_social_links()`. Escape the text values with `esc()`.
4. In `home.php`, honor `$showCollections`, `$showRecentItems`, and `$showSearchForm`.
5. Ship default images in `assets/images/`: `logo.webp` or `logo.png`, `og-default.png`, and `favicon.png`.

Image assets resolve differently from templates. For the logo, favicon, and Open Graph image, Emun uses the administrator's upload first, then the active theme's file. The `default` theme's file is used only while its published assets exist, which normally means only while `default` is the active theme. A theme must therefore ship all three default images itself; otherwise the corresponding URL points to a missing file. See [Theme Assets](theme-assets.md#site-settings-images).

See [Site Settings](../site-settings.md#theme-integration) for the helper reference.

## Recommended Development Workflow

A practical development workflow is:

```text
Create Theme Directory
        ↓
Add theme.json
        ↓
Create layout.php
        ↓
Create Page Templates
        ↓
Add Partials and Assets
        ↓
Test Templates Locally
        ↓
Create Screenshot
        ↓
Package ZIP
        ↓
Install Through Theme Manager
        ↓
Activate Theme
        ↓
Verify Public Pages and Assets
```

## Next Steps

Continue with these guides to understand the theme system in more detail:

1. [Template Variables](template-variables.md)
2. [Template Partials](template-partials.md)
3. [Theme Functions](theme-functions.md)
4. [Theme Assets](theme-assets.md)
5. [Asset Publishing](asset-publishing.md)
6. [Site Settings Integration](../site-settings.md#theme-integration)