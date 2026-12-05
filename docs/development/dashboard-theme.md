# Dashboard Theme

This document defines the layout architecture, rendering rules, UI conventions, and theme contracts used by the Emun Dashboard.

All dashboard modules must follow the rules described here.

The purpose of this document is to ensure that every dashboard page remains visually and structurally consistent.

---

# Dashboard Layout Philosophy

Unlike the public repository, the Dashboard does not support multiple themes.

The Dashboard uses a single internal layout system.

Architecture:

```text
Dashboard Layout
        ↓
Dashboard Modules
        ↓
Rendered Pages
```

All modules share the same visual foundation.

Examples:

```text
Collections
Items
Files
Themes
Settings
```

Every module must render through the same dashboard layout.

---

# Dashboard Layout Structure

Current structure:

```text
app/Views/dashboard/
├── baseof.php
│
├── collections/
├── items/
├── files/
├── themes/
├── settings/
│
└── partials/
    ├── head.php
    ├── header.php
    ├── flash.php
    └── footer.php
```

This structure should remain stable.

---

# Base Layout

Main layout:

```text
app/Views/dashboard/baseof.php
```

Purpose:

* HTML skeleton
* Global header
* Global footer
* Flash messages
* Shared assets

All dashboard pages must extend this file.

---

# Base Layout Contract

Current implementation:

```php
<!doctype html>
<html lang="en">

<head>
    <?= $this->include(
        'dashboard/partials/head'
    ) ?>
</head>

<body>

    <?= $this->include(
        'dashboard/partials/header'
    ) ?>

    <main>

        <?= $this->include(
            'dashboard/partials/flash'
        ) ?>

        <?= $this->renderSection(
            'content'
        ) ?>

    </main>

    <?= $this->include(
        'dashboard/partials/footer'
    ) ?>

</body>

</html>
```

This contract must remain compatible with all modules.

---

# Required View Structure

Every dashboard page should follow:

```php
<?= $this->extend(
    'dashboard/baseof'
) ?>

<?= $this->section(
    'content'
) ?>

<h1>Dashboard Page</h1>

<?= $this->endSection() ?>
```

The content section is the only area that module views should control.

---

# Rendering Flow

Dashboard rendering process:

```text
Controller
        ↓
View
        ↓
dashboard/baseof.php
        ↓
Partials
        ↓
HTML Output
```

Views should never bypass the dashboard layout.

---

# Shared Partials

## head.php

Location:

```text
app/Views/dashboard/partials/head.php
```

Responsibilities:

* Page title
* Meta tags
* CSS assets
* Global scripts

Should not contain page-specific logic.

---

## header.php

Location:

```text
app/Views/dashboard/partials/header.php
```

Responsibilities:

* Navigation
* Branding
* User menu
* Logout action

Should remain consistent across modules.

---

## flash.php

Location:

```text
app/Views/dashboard/partials/flash.php
```

Responsibilities:

* Success messages
* Error messages
* Validation messages

All modules should use this partial.

Example:

```php
return redirect()
    ->back()
    ->with(
        'success',
        'Theme activated.'
    );
```

---

## footer.php

Location:

```text
app/Views/dashboard/partials/footer.php
```

Responsibilities:

* Footer content
* Shared JavaScript
* Version information

---

# Dashboard Assets

Dashboard assets should be stored separately from frontend themes.

Recommended structure:

```text
public/
└── assets/
    ├── css/
    ├── js/
    └── images/
```

Dashboard assets must never be placed inside:

```text
public/themes/
```

because that directory belongs exclusively to frontend themes.

---

# Dashboard Navigation

Navigation links should always use route names.

Good:

```php
route_to('dashboard')
```

Good:

```php
route_to('themes.index')
```

Bad:

```php
'/dash'
```

Bad:

```php
'/dash/themes'
```

Named routes prevent broken links during refactoring.

---

# Page Titles

Every dashboard page should provide a clear heading.

Example:

```php
<h1>Themes</h1>
```

Avoid generic titles such as:

```php
<h1>Dashboard</h1>
```

unless the page is the actual dashboard homepage.

---

# Flash Message Rules

Actions that modify state should provide feedback.

Examples:

```text
Theme Installed
Theme Activated
Theme Deleted
Collection Saved
File Uploaded
```

Good:

```php
->with(
    'success',
    'Theme installed successfully.'
)
```

Bad:

```php
// no user feedback
```

---

# Form Rules

All forms must:

Use CSRF protection:

```php
<?= csrf_field() ?>
```

Use POST for state-changing actions.

Examples:

```text
Create
Update
Delete
Activate
Upload
```

Avoid GET requests for state changes.

---

# Action Button Conventions

Recommended labels:

```text
Create
Edit
Delete
Activate
Upload
Save
Cancel
```

Avoid inconsistent wording:

```text
Run
Execute
Launch
```

for standard CRUD operations.

---

# Active State Convention

When an entity is already active:

Good:

```html
<button
    type="button"
    disabled
>
    Activated
</button>
```

Bad:

```html
<button>
    Activate
</button>
```

when activation is no longer possible.

This pattern is currently used by Theme Manager.

---

# Dashboard Card Layout

For management screens, cards are preferred over large tables when displaying rich metadata.

Example:

```text
Theme Screenshot
Theme Metadata
Actions
```

Cards provide better visual organization for:

* Themes
* Future Plugins

Tables remain appropriate for:

* Collections
* Items
* Files

Item metadata forms are rendered according to the selected Metadata Schema. They belong to the Items management workflow and do not require a separate Metadata Profiles card or Dashboard module.

---

# Output Escaping

All user-controlled content must be escaped.

Good:

```php
<?= esc(
    $theme['name']
) ?>
```

Bad:

```php
<?= $theme['name'] ?>
```

Escape by default.

---

# Dashboard Controller Output Contract

Controllers should pass structured data only.

Example:

```php
return view(
    'dashboard/themes/index',
    [
        'themes' => $themes,
        'activeTheme' => $activeTheme,
    ]
);
```

Views should not fetch additional data independently.

---

# Theme Manager as UI Reference

The Theme Manager module currently acts as the reference implementation for dashboard UI development.

It demonstrates:

* Card-based layouts
* Screenshots
* Metadata rendering
* Form handling
* File uploads
* Flash messaging
* Action buttons
* Route usage

Future modules should follow similar patterns where appropriate.

---

# Future Dashboard Theme Evolution

The Dashboard currently uses a fixed internal layout.

Future versions may introduce:

```text
Dashboard Dark Mode
Dashboard Color Schemes
Dashboard Preferences
```

However, these features should extend the existing layout system rather than replace it.

Dashboard modules must remain compatible with:

```text
dashboard/baseof.php
```

as the single source of layout rendering.

---

# Development Checklist

Before creating a new dashboard page:

* Extends dashboard/baseof
* Uses content section
* Uses route names
* Uses CSRF protection
* Escapes output
* Supports flash messages
* Uses shared partials
* Avoids hardcoded URLs

If all requirements are met, the page is compatible with the Emun Dashboard Theme architecture.

---

# Summary

The Dashboard Theme system is intentionally simple.

Core contract:

```text
baseof.php
        ↓
partials/
        ↓
content section
        ↓
module views
```

All dashboard modules should follow this structure to ensure consistency, maintainability, and a predictable user experience throughout Emun.