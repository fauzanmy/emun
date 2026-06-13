# Theme Installer

Emun includes a built-in Theme Installer that allows themes to be installed directly from ZIP packages.

The installer is available from:

```text
Dashboard
    ↓
Themes
    ↓
Install Theme
```

This eliminates the need to manually extract files into the application directory.

---

# How the Installer Works

The installation process follows a simple workflow:

```text
Upload ZIP
        ↓
Validate Archive
        ↓
Validate Theme Structure
        ↓
Validate theme.json
        ↓
Validate layout.php
        ↓
Install Theme
```

Only valid themes can be installed.

---

# ZIP Package Structure

A theme must be packaged as a ZIP archive.

Example:

```text
academic.zip
└── academic/
    ├── theme.json
    ├── layout.php
    └── assets/
```

The first directory inside the ZIP becomes the theme directory.

After installation:

```text
app/Views/themes/
└── academic/
```

---

# Minimal Theme Package

The smallest valid package:

```text
minimal.zip
└── minimal/
    ├── theme.json
    └── layout.php
```

This package can be installed and activated immediately.

---

# Complete Theme Package

Example:

```text
academic.zip
└── academic/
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

All additional files are optional.

---

# Required Files

Every installable theme must contain:

```text
theme.json
layout.php
```

Without these files the installer rejects the package.

---

# theme.json Requirements

Minimal example:

```json
{
    "name": "Academic Theme",
    "version": "1.0.0"
}
```

Required fields:

* name
* version

Optional fields:

* author
* description
* homepage
* license

See:

```text
theme-json.md
```

for detailed metadata documentation.

---

# Directory Naming

The top-level directory becomes the theme slug.

Example:

```text
academic.zip
└── academic/
```

Theme slug:

```text
academic
```

After installation:

```text
app/Views/themes/academic/
```

The slug is generated automatically.

No slug field is required inside `theme.json`.

---

# Screenshot Support

Themes may include:

```text
screenshot.png
screenshot.jpg
screenshot.jpeg
screenshot.webp
```

Example:

```text
academic/
├── screenshot.jpg
├── theme.json
└── layout.php
```

The screenshot is displayed in the Theme Manager.

---

# Asset Support

Themes may include:

```text
assets/
├── css/
├── js/
├── images/
└── fonts/
```

Assets are installed together with the theme.

Assets are not published until the theme is activated.

---

# Installation Destination

Installed themes are stored in:

```text
app/Views/themes/
```

Example:

```text
app/Views/themes/
├── default/
└── academic/
```

Theme source files remain outside the public web root.

---

# Activation After Installation

Installing a theme does not activate it automatically.

Workflow:

```text
Install Theme
        ↓
Theme Available
        ↓
Activate Theme
```

To activate:

```text
Dashboard
    ↓
Themes
    ↓
Activate
```

---

# Duplicate Theme Protection

Emun prevents accidental overwrites.

Example:

```text
academic/
```

already exists.

Installing another package containing:

```text
academic/
```

results in:

```text
Installation Failed
Theme already exists
```

The existing theme remains unchanged.

---

# Validation Rules

A theme package is rejected when:

## Invalid ZIP

Example:

```text
academic.rar
```

Only ZIP archives are supported.

---

## Missing theme.json

Example:

```text
academic/
└── layout.php
```

Rejected.

---

## Missing layout.php

Example:

```text
academic/
└── theme.json
```

Rejected.

---

## Invalid JSON

Example:

```json
{
    "name": "Academic Theme",
}
```

Rejected because the JSON format is invalid.

---

## Missing Required Metadata

Example:

```json
{
    "author": "Example"
}
```

Rejected because:

```text
name
version
```

are missing.

---

# Security Considerations

The installer performs validation before extraction.

Checks include:

* ZIP validation
* Theme structure validation
* Metadata validation
* Duplicate theme protection

Only validated themes are installed.

---

# Updating a Theme

Current versions of Emun do not support in-place theme updates.

Recommended workflow:

```text
Delete Theme
        ↓
Install New Version
        ↓
Activate Theme
```

Future releases may provide dedicated theme update functionality.

---

# Packaging Best Practices

## Include Metadata

Recommended:

```json
{
    "name": "Academic Theme",
    "version": "1.0.0",
    "author": "Academic Project",
    "description": "Modern academic repository theme.",
    "homepage": "https://example.com",
    "license": "MIT"
}
```

---

## Include Screenshot

Provide:

```text
screenshot.jpg
```

or:

```text
screenshot.png
```

to improve the Theme Manager experience.

---

## Include Assets

Provide:

```text
assets/
```

even if the theme is simple.

This makes future customization easier.

---

# Example Installation Workflow

```text
Create Theme
        ↓
Add Screenshot
        ↓
Create ZIP Package
        ↓
Upload Through Dashboard
        ↓
Install Theme
        ↓
Activate Theme
        ↓
Publish Assets
```

This is the recommended workflow for both theme developers and repository administrators.

---

# Next Steps

After learning how theme installation works, continue with:

1. Theme Manager Documentation
2. Dashboard Theme Management
3. Advanced Theme Development

These guides explain how installed themes are managed and activated inside Emun.
