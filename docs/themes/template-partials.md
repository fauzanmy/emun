# Theme Partials

This document describes the partial templates used by an Emun theme and how they are included in the main layout.

## Overview

Theme partials are reusable view files stored in the `partials/` directory.

The default theme includes four partials:

```text
partials/
├── head.php
├── header.php
├── menu.php
└── footer.php
```

The main `layout.php` includes these partials to build the page structure.

## Layout Integration

The default layout includes partials in the following order:

1. `head.php` — HTML document metadata and stylesheet references.
2. `header.php` — Site header and navigation area.
3. `menu.php` — Navigation links, included by `header.php`.
4. `footer.php` — Footer information.

The main content is rendered between the header and footer using the `content` section.

Example from `layout.php`:

```php
<!DOCTYPE html>
<html lang="en">
<head>
    <?= $this->include(theme_view('partials/head')) ?>
</head>
<body>
    <?= $this->include(theme_view('partials/header')) ?>

    <main>
        <section>
            <?= $this->renderSection('content') ?>
        </section>
    </main>

    <?= $this->include(theme_view('partials/footer')) ?>
</body>
</html>
```

Use `theme_view()` to resolve partial paths within the active theme.

## head.php

**Purpose:** Defines the document metadata and page title.

The default implementation provides:

- Character encoding.
- Responsive viewport configuration.
- Dynamic document title.
- Favicon reference.
- Dashboard stylesheet reference.

### Variables and Settings

| Name | Description |
|---|---|
| `$pageTitle` | Optional page title. Defaults to an empty string when not provided. |
| `Site.siteTitle` | Site title. Falls back to `Emun Repository` when the setting is null. |
| `Site.siteTagline` | Site tagline. Defaults to an empty string when the setting is null. |

### Document Title

The title is generated using the following priority:

1. If `$pageTitle` is not empty: `Page Title - Site Title`.
2. Otherwise, if the site tagline is not empty: `Site Tagline - Site Title`.
3. Otherwise: `Site Title`.

All dynamic title values are escaped using `esc()`.

### Asset References

The default implementation references:

```php
<link rel="shortcut icon" type="image/png" href="/favicon.ico">
<link rel="stylesheet" href="<?= base_url('dashboard/css/style.css') ?>">
```

A custom theme may replace these references with its own favicon and stylesheet paths.

## header.php

**Purpose:** Displays the main site header.

The default implementation contains:

- The navigation menu.
- The site title.
- The site tagline.
- The site description.

### Settings

The header reads the following site settings:

| Setting | Description |
|---|---|
| `Site.siteTitle` | Site title displayed as the main heading. |
| `Site.siteTagline` | Site tagline displayed below the title. |
| `Site.siteDesc` | Site description displayed below the tagline. |

Dynamic setting values are escaped using `esc()`.

### Menu Inclusion

The header includes the navigation menu:

```php
<div class="menu">
    <?= $this->include(theme_view('partials/menu')) ?>
</div>
```

This keeps navigation markup separate from the header presentation.

## menu.php

**Purpose:** Displays the site's navigation links and authentication-related actions.

The default implementation provides:

| Element | Behavior |
|---|---|
| Logo | Links to the `emun.home` route. |
| Menu toggle | Displays a button with the `menuToggle` ID. |
| Dashboard | Displayed when the authenticated user belongs to the `admin` group. |
| Logout | Displayed when the user is logged in. |
| Login | Displayed when the user is not logged in. |

### Authentication Checks

The default menu uses CodeIgniter Shield authentication methods:

```php
auth()->user()?->inGroup('admin')
```

Checks whether the current authenticated user belongs to the `admin` group.

```php
auth()->loggedIn()
```

Checks whether a user is currently logged in.

### Named Routes

The menu uses these named routes:

| Route Name | Purpose |
|---|---|
| `emun.home` | Site homepage. |
| `dashboard` | Admin dashboard. |
| `logout` | User logout. |
| `login` | User login. |

Use `url_to()` to generate URLs from named routes rather than hardcoding route paths.

### Customization

A custom theme may change the menu markup, styling, and navigation presentation while preserving the intended route destinations and authentication behavior.

The `menuToggle` ID is used by the default menu's frontend behavior. If a custom theme retains the menu toggle button, its JavaScript must implement the corresponding interaction.

## footer.php

**Purpose:** Displays page rendering information and the site copyright.

The default implementation contains two sections.

### Environment Information

```php
<p>Page rendered in {elapsed_time} seconds using {memory_usage} MB of memory.</p>
```

The placeholders display page execution time and memory usage when processed by CodeIgniter's output system.

### Copyright

```php
<p>&copy; <?= date('Y') ?> <?= esc(setting('Site.siteTitle')) ?></p>
```

The copyright year is generated dynamically using PHP's `date('Y')`, while the site title comes from the `Site.siteTitle` setting and is escaped using `esc()`.

## Creating Custom Partials

Themes may organize their own reusable partials inside the `partials/` directory.

For example:

```text
your-theme/
├── layout.php
├── home.php
├── page.php
└── partials/
    ├── head.php
    ├── header.php
    ├── menu.php
    ├── footer.php
    └── breadcrumb.php
```

Include a partial using the CI4 View Renderer:

```php
<?= $this->include(theme_view('partials/breadcrumb')) ?>
```

You may create additional partials as needed. There is no requirement to use exactly the same markup or visual structure as the default theme.

Keep reusable presentation elements separate when doing so improves readability and maintainability.

## Important Notes

- Partial files are PHP views rendered through the CodeIgniter View Renderer.
- Use `theme_view()` when resolving theme template paths.
- Use `esc()` for escaping dynamic values displayed in HTML.
- Use `url_to()` for named routes and `base_url()` for application-relative asset URLs.
- The default partials are examples, not mandatory markup for custom themes.
- Keep route names and authentication checks consistent with the application's actual functionality.
- Theme assets must be available in the published theme directory before they can be served to visitors.