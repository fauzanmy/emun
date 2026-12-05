# Theme Overview

Emun includes a lightweight theme system designed to make frontend customization simple and accessible.

The theme architecture is inspired by modern content management systems and static site generators, while remaining easy to understand for beginners.

The goal is straightforward:

> Create a complete theme with the smallest possible amount of code.

---

# Design Philosophy

Many theme systems become difficult to maintain because they require developers to create dozens of templates before a theme becomes usable.

Emun takes a different approach.

A theme can start with only two required files:

```text
mytheme/
├── theme.json
└── layout.php
```

Everything else is optional.

As a theme grows, additional templates can be added to customize specific parts of the repository.

---

# Theme Location

Themes are stored in:

```text
app/Views/themes/
```

Example:

```text
app/Views/themes/
├── default/
└── rembele/
```

Each directory represents a single theme.

The directory name automatically becomes the theme slug.

---

# Theme Structure

A complete theme may contain:

```text
mytheme/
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
    ├── js/
    ├── images/
    └── fonts/
```

However, only a small portion of these files are required.

---

# Required Files

Every theme must provide:

```text
theme.json
layout.php
```

## theme.json

Contains theme metadata.

Example:

```json
{
    "name": "My Theme",
    "version": "1.0.0"
}
```

## layout.php

The main frontend layout used to render repository pages.

Without this file, the theme cannot be activated.

---

# Optional Templates

Themes may provide specialized templates.

| Template    | Purpose              |
| ----------- | -------------------- |
| home.php    | Repository homepage  |
| page.php    | Repository item page |
| section.php | Collection page      |
| search.php  | Search results page  |

These templates allow themes to customize specific repository views.

---

# Template Resolution

The current `theme_view()` helper resolves templates only within the active theme.

Resolution order:

1. Use the requested template when it exists in the active theme.
2. Otherwise, use that same theme's `layout.php`.
3. If neither file exists, throw a `RuntimeException`.

It does **not** fall back to the equivalent template in the bundled `default` theme.

Example:

```text
app/Views/themes/rembele/
├── theme.json
├── layout.php
└── home.php
```

If the active theme does not contain `search.php`, the resolver returns `themes/rembele/layout`, not `themes/default/search`.

A usable active theme therefore needs `theme.json` and `layout.php`. Individual page templates and partials can be added as needed, but a missing requested template is rendered through the active theme's layout fallback.

---

# Theme Assets

Theme assets are stored inside the theme directory.

Example:

```text
assets/
├── css/
├── js/
├── images/
└── fonts/
```

Assets are automatically published when a theme is activated.

Source:

```text
app/Views/themes/mytheme/assets/
```

Published location:

```text
public/themes/mytheme/
```

---

# Theme Screenshots

Themes may include an optional screenshot preview.

Supported filenames:

```text
screenshot.png
screenshot.jpg
screenshot.jpeg
screenshot.webp
```

Example:

```text
mytheme/
├── screenshot.jpg
├── theme.json
└── layout.php
```

Screenshots are displayed in the Theme Manager and help users preview a theme before activation.

---

# Theme Manager

Emun includes a built-in Theme Manager available from the Dashboard.

Features:

* Theme discovery
* Theme activation
* Theme installation
* Theme deletion
* Screenshot preview
* Theme metadata display

Theme management can be performed without editing configuration files.

---

# Theme Installation

Themes can be installed directly from ZIP packages.

Example:

```text
rembele.zip
└── rembele/
    ├── theme.json
    ├── layout.php
    └── assets/
```

Upload the ZIP file through the Dashboard Theme Manager.

Emun automatically validates and installs the theme.

---

# Theme Lifecycle

Theme activation follows the workflow below:

```text
Activate Theme
        ↓
Publish Assets
        ↓
Remove Assets From Inactive Themes
        ↓
Save Active Theme
```

Only the active theme assets remain publicly available.

---

# Security Model

Theme source files remain outside the public web root.

Source:

```text
app/Views/themes/
```

Public:

```text
public/themes/
```

Only assets are published.

Templates remain private and cannot be accessed directly through the browser.

---

# Recommended Reading

After understanding the theme overview, continue with:

1. theme-json.md
2. creating-theme.md
3. asset-publishing.md
4. screenshots.md
5. installer.md

These guides explain how to build, package, and distribute Emun themes.
