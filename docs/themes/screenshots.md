# Theme Screenshots

Emun supports optional theme screenshots.

Screenshots allow users to preview a theme directly from the Theme Manager before activation.

This helps administrators quickly identify installed themes and compare their appearance.

---

# Why Screenshots Matter

Without screenshots, themes are displayed only by name and metadata.

Example:

```text
Academic Theme
Version: 1.0.0
Author: Academic Project
```

With screenshots:

```text
┌─────────────────────┐
│ Theme Preview       │
└─────────────────────┘

Academic Theme
Version: 1.0.0
Author: Academic Project
```

This provides a much better user experience inside the Dashboard.

---

# Supported Formats

Emun automatically detects the following screenshot formats:

```text
screenshot.png
screenshot.jpg
screenshot.jpeg
screenshot.webp
```

The filename must begin with:

```text
screenshot
```

and use one of the supported extensions.

---

# Theme Structure

Example:

```text
academic/
├── theme.json
├── layout.php
├── screenshot.jpg
└── assets/
```

The screenshot file must be placed in the root of the theme directory.

---

# Detection Order

When loading a theme, Emun searches for screenshots using the following order:

```text
screenshot.png
        ↓
screenshot.jpg
        ↓
screenshot.jpeg
        ↓
screenshot.webp
```

The first matching file is used.

---

# Display in Theme Manager

Theme screenshots are displayed automatically in:

```text
Dashboard
    ↓
Themes
```

No additional configuration is required.

If a screenshot exists, Emun will display a preview card.

If no screenshot exists, the theme remains fully functional.

---

# Screenshot Is Optional

A screenshot is not required.

The following theme is valid:

```text
academic/
├── theme.json
└── layout.php
```

However, providing a screenshot is strongly recommended.

---

# Recommended Dimensions

Emun does not enforce specific image dimensions.

Recommended sizes:

```text
1200 × 900
```

or

```text
1280 × 960
```

Recommended aspect ratio:

```text
4:3
```

This usually provides a clean preview inside the Theme Manager.

---

# File Size Recommendations

Keep screenshots reasonably small.

Recommended:

```text
< 500 KB
```

Large screenshots increase theme package size unnecessarily.

---

# Screenshot Packaging

When packaging a theme:

```text
academic.zip
└── academic/
    ├── theme.json
    ├── layout.php
    ├── screenshot.jpg
    └── assets/
```

The screenshot file is included inside the ZIP package.

---

# Installation Behavior

During installation:

```text
Upload ZIP
        ↓
Extract Theme
        ↓
Validate Theme
        ↓
Detect Screenshot
        ↓
Install Theme
```

No additional configuration is required.

---

# Security Model

Screenshots are not published as theme assets.

Unlike:

```text
assets/
├── css/
├── js/
├── images/
└── fonts/
```

screenshots remain inside:

```text
app/Views/themes/
```

Example:

```text
app/Views/themes/academic/screenshot.jpg
```

The Theme Manager serves screenshots through a dedicated controller endpoint.

This approach keeps screenshots private while still allowing previews inside the Dashboard.

---

# Replacing a Screenshot

To update a screenshot:

```text
Replace screenshot.jpg
        ↓
Refresh Theme Manager
```

The new image will be displayed automatically.

No reactivation is required.

---

# Best Practices

## Show Real Content

Use screenshots that demonstrate actual repository pages.

Good examples:

```text
Homepage
Collection Page
Item Page
Search Results
```

Avoid empty layouts.

---

## Use Consistent Branding

Include:

* Theme colors
* Typography
* Navigation
* Repository content

This helps users evaluate the theme quickly.

---

## Avoid Excessive Image Editing

The screenshot should represent the real appearance of the theme.

Users expect the preview to match the actual frontend experience.

---

# Example Theme

```text
academic/
├── theme.json
├── layout.php
├── home.php
├── page.php
├── section.php
├── search.php
├── screenshot.jpg
└── assets/
```

This structure is fully compatible with the Emun Theme Manager.

---

# Summary

Theme screenshots are optional but recommended.

They provide:

* Better theme discovery
* Better theme comparison
* Improved user experience
* Visual previews before activation

A single screenshot file is enough to make a theme feel significantly more polished inside the Emun Dashboard.
