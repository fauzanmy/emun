# Creating Your First Theme

This guide walks through the process of creating a custom Emun theme from scratch.

By the end of this guide, you will have a fully installable theme that can be activated from the Theme Manager.

---

# Theme Requirements

Every Emun theme must contain:

```text
theme.json
layout.php
```

Everything else is optional.

Minimal theme:

```text
mytheme/
├── theme.json
└── layout.php
```

---

# Step 1: Create Theme Directory

Create a new theme directory:

```text
app/Views/themes/
└── academic/
```

The directory name automatically becomes the theme slug.

In this example:

```text
academic
```

becomes the theme identifier.

---

# Step 2: Create theme.json

Create:

```text
academic/
└── theme.json
```

Content:

```json
{
    "name": "Academic Theme",
    "version": "1.0.0"
}
```

This is the minimum metadata required by Emun.

---

# Step 3: Create layout.php

Create:

```text
academic/
└── layout.php
```

Example:

```php
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <title><?= esc($title ?? 'Emun') ?></title>
</head>

<body>

    <header>
        <h1>Academic Theme</h1>
    </header>

    <main>
        <?= $this->renderSection('content') ?>
    </main>

</body>

</html>
```

The layout file acts as the main wrapper for all repository pages.

---

# Step 4: Create Home Template

Create:

```text
academic/
└── home.php
```

Example:

```php
<?= $this->extend('themes/academic/layout') ?>

<?= $this->section('content') ?>

<h2>Welcome to Academic Theme</h2>

<p>
    This is the repository homepage.
</p>

<?= $this->endSection() ?>
```

Visit:

```text
/
```

to see the custom homepage.

---

# Step 5: Create Collection Template

Create:

```text
academic/
└── section.php
```

Example:

```php
<?= $this->extend('themes/academic/layout') ?>

<?= $this->section('content') ?>

<h2>Collection Page</h2>

<?= $this->endSection() ?>
```

Used for:

```text
/collections/{slug}
```

---

# Step 6: Create Item Template

Create:

```text
academic/
└── page.php
```

Example:

```php
<?= $this->extend('themes/academic/layout') ?>

<?= $this->section('content') ?>

<h2>Repository Item</h2>

<?= $this->endSection() ?>
```

Used for:

```text
/items/{slug}
```

---

# Step 7: Create Search Template

Create:

```text
academic/
└── search.php
```

Example:

```php
<?= $this->extend('themes/academic/layout') ?>

<?= $this->section('content') ?>

<h2>Search Results</h2>

<?= $this->endSection() ?>
```

Used for:

```text
/search
```

---

# Step 8: Add Theme Assets

Create:

```text
academic/
└── assets/
    ├── css/
    ├── js/
    ├── images/
    └── fonts/
```

Example:

```text
academic/
└── assets/
    └── css/
        └── style.css
```

---

# Loading Theme Assets

Use the Emun helper:

```php
<link
    rel="stylesheet"
    href="<?= theme_asset(
        'css/style.css'
    ) ?>"
>
```

Example output:

```text
/themes/academic/css/style.css
```

The correct URL is generated automatically based on the active theme.

---

# URL Generation

Theme developers must use `url_to()` when generating links and form actions for named application routes.

Do not use `route_to()` for navigation URLs in theme templates.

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

`url_to()` generates an absolute URL using the configured `app.baseURL`. This ensures that theme navigation works correctly regardless of the Emun installation path or environment.

### Item URL Fallback

When generating item URLs, always use the item's `slug` with a fallback to its `ulid`:

```php
url_to('emun.items.show', $item['slug'] ?: $item['ulid'])
```

This ensures that item links remain valid even when an item does not have a slug.

### URL Generation Guidelines

| Purpose | Helper |
|---|---|
| Named application routes | `url_to()` |
| Public theme assets | `theme_asset()` |
| Other public assets | `base_url()` |

Never hardcode domains, installation paths, or application URLs in theme templates.

For complete routing standards, see [Routing Conventions](../development/routing-conventions.md).

---

# Step 9: Add Screenshot

Optional but recommended.

Create:

```text
academic/
└── screenshot.jpg
```

Supported formats:

```text
screenshot.png
screenshot.jpg
screenshot.jpeg
screenshot.webp
```

The screenshot is displayed inside the Theme Manager.

---

# Complete Theme Structure

Example:

```text
academic/
├── theme.json
├── layout.php
├── home.php
├── page.php
├── section.php
├── search.php
│
├── screenshot.jpg
│
├── partials/
│   ├── header.php
│   ├── footer.php
│   └── menu.php
│
└── assets/
    ├── css/
    │   └── style.css
    ├── js/
    ├── images/
    └── fonts/
```

---

# Install Through Theme Manager

Package the theme:

```text
academic.zip
└── academic/
```

Upload the ZIP file using:

```text
Dashboard
    ↓
Themes
    ↓
Install Theme
```

Emun will:

```text
Validate ZIP
        ↓
Validate theme.json
        ↓
Validate layout.php
        ↓
Install Theme
```

If validation succeeds, the theme becomes available in Theme Manager.

---

# Activate the Theme

Open:

```text
Dashboard
    ↓
Themes
```

Click:

```text
Activate
```

Theme activation performs:

```text
Publish Assets
        ↓
Remove Assets From Inactive Themes
        ↓
Save Active Theme
```

The theme is immediately available on the public repository.

---

# Theme Fallback Behavior

Themes do not need to implement every template.

Example:

```text
academic/
├── layout.php
└── home.php
```

Default theme:

```text
default/
├── page.php
├── section.php
└── search.php
```

Result:

```text
home.php    → academic/home.php
page.php    → default/page.php
section.php → default/section.php
search.php  → default/search.php
```

This allows themes to start small and grow over time.

---

# Recommended Development Workflow

A practical workflow is:

```text
Create Theme
        ↓
Test Locally
        ↓
Add Screenshot
        ↓
Package ZIP
        ↓
Install Through Theme Manager
        ↓
Activate
        ↓
Verify Public Pages
```

This workflow closely matches how end users will install and use your theme.

---

# Next Steps

After creating your first theme, continue with:

1. screenshots.md
2. asset-publishing.md
3. installer.md

These guides explain how screenshots, assets, and theme packages work in more detail.
