# Theme Asset Publishing

This document explains how Emun publishes theme assets from the source directory to the public directory when a theme is activated.

## Overview

Emun stores theme source files and publicly accessible assets separately.

Theme source assets are stored in:

```text
app/Views/themes/<slug>/assets/
```

Published assets are served from:

```text
public/themes/<slug>/
```

The `ThemeManager` class handles asset publishing during theme activation.

## Source and Destination

For example, consider a theme named `academic`:

```text
app/Views/themes/academic/
└── assets/
    ├── css/
    │   └── style.css
    ├── js/
    │   └── main.js
    └── images/
        └── logo.png
```

After publishing, the public directory becomes:

```text
public/themes/academic/
├── css/
│   └── style.css
├── js/
│   └── main.js
└── images/
    └── logo.png
```

The source `assets/` directory itself is not included in the public path.

## When Publishing Happens

Asset publishing is triggered when an administrator activates a theme through the Theme Manager.

The activation process is handled by:

```php
ThemeManager::activate(string $slug)
```

The method performs the following operations:

1. Validate the theme slug.
2. Check whether the theme directory exists.
3. Validate the theme metadata.
4. Publish assets if the source `assets/` directory exists.
5. Save the active theme setting.
6. Remove published directories belonging to inactive themes.

If the theme has no `assets/` directory, the publishing operation is skipped.

## Publishing Process

The `ThemeManager::publishAssets()` method performs the following steps.

### 1. Validate the Theme Slug

The theme slug must contain only:

- Letters (`a-z`, `A-Z`)
- Numbers (`0-9`)
- Hyphens (`-`)
- Underscores (`_`)

Invalid slugs are rejected.

### 2. Locate the Source Directory

The source directory is:

```text
app/Views/themes/<slug>/assets/
```

Publishing fails if this directory does not exist.

### 3. Create a Temporary Directory

Emun creates a temporary directory next to the destination:

```text
public/themes/<slug>_tmp_<timestamp>/
```

The directory is created with permissions `0755`.

### 4. Copy Assets

All files and subdirectories inside the source `assets/` directory are recursively copied into the temporary directory.

The original source assets remain unchanged.

### 5. Replace the Published Directory

If the existing published directory is present, Emun removes it before renaming the temporary directory to the final destination:

```text
public/themes/<slug>/
```

The temporary-directory staging helps avoid exposing a partially copied directory during the copy phase. However, replacement is not a fully atomic directory swap because the previous destination is removed before the rename.

### 6. Complete Publishing

If the operation succeeds, the published directory contains the current source assets.

If the operation fails, the method returns `false` and attempts to remove the temporary directory.

## Cleanup of Inactive Theme Assets

After publishing the selected theme's assets, `ThemeManager::activate()` calls:

```php
cleanupPublishedThemes($slug);
```

This method checks directories inside:

```text
public/themes/
```

It removes published theme directories whose names do not match the newly selected active theme.

For example, before activating `academic`:

```text
public/themes/
├── default/
├── academic/
└── modern/
```

After cleanup:

```text
public/themes/
└── academic/
```

Only the selected theme's published directory is retained.

This cleanup applies to published asset directories. It does not remove installed theme source directories under `app/Views/themes/`.

## Saving the Active Theme

After asset publishing and before cleanup, Emun saves the selected theme using:

```php
setting()->set('Emun.theme', $slug);
```

The setting is saved before the cleanup, so the previous theme keeps its assets when saving fails.

If saving the setting fails, activation returns `false`.

The publishing