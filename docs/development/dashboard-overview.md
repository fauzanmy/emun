# Dashboard Overview

This document describes the architecture, design principles, conventions, and development rules of the Emun Dashboard.

The Dashboard is the administrative interface used to manage repository content, files, themes, settings, and system modules.

This document serves as the primary reference for dashboard development.

---

# Purpose

The Dashboard exists to separate repository administration from public repository access.

Architecture:

```text
Public Repository
        ↑
Repository Data
        ↓
Dashboard
```

Public visitors consume repository content.

Administrators manage repository content through the Dashboard.

This separation keeps the public frontend simple while allowing the administration area to grow independently.

---

# Dashboard Philosophy

The Dashboard follows the same philosophy as the rest of Emun:

> Simple to start, flexible to grow.

Development should prioritize:

* Simplicity
* Predictability
* Consistency
* Maintainability

The goal is not to build a complex admin framework.

The goal is to build a clean repository administration interface.

---

# Dashboard Architecture

Current Dashboard modules:

```text
Dashboard
├── Collections
├── Items
├── Files
├── Themes
└── Settings
```

The Metadata Schema System supports metadata management for Items. It is implemented through schema definitions, validation, metadata services, and dashboard forms rather than being a separate top-level Dashboard module.

The Sitemap is a public-facing feature. Its configuration is managed through Site Settings; it is not a separate Dashboard module.

Future modules may include:

```text
Dashboard
├── Activity
├── Tag Manager
├── REST API
└── Auto Update
```

Each module should remain independent.

Modules should communicate through services, models, and repository data rather than direct coupling.

---

# Route Architecture

Dashboard routes are grouped under:

```text
/dash
```

Examples:

```text
/dash
/dash/collections
/dash/items
/dash/files
/dash/themes
/dash/settings
```

All dashboard routes should:

* Require authentication
* Use route names
* Avoid hardcoded URLs

Good:

```php
route_to('themes.index')
```

Bad:

```php
'/dash/themes'
```

Using route names prevents broken links when routes change.

Public endpoints, such as the Sitemap, belong to the public-facing route architecture rather than the `/dash` route group.

---

# Dashboard Layout System

All dashboard pages share a common layout.

Layout file:

```text
app/Views/dashboard/baseof.php
```

Purpose:

* HTML skeleton
* Header
* Footer
* Flash messages
* Shared UI components

---

# Dashboard Layout Contract

Current structure:

```text
app/Views/dashboard/
├── baseof.php
└── partials/
    ├── head.php
    ├── header.php
    ├── footer.php
    └── flash.php
```

All dashboard pages must extend:

```php
dashboard/baseof
```

Example:

```php
<?= $this->extend(
    'dashboard/baseof'
) ?>

<?= $this->section(
    'content'
) ?>

<h1>Dashboard</h1>

<?= $this->endSection() ?>
```

This contract must remain stable.

---

# Layout Rendering Flow

Dashboard rendering flow:

```text
Controller
        ↓
View
        ↓
dashboard/baseof.php
        ↓
Partials
        ↓
Rendered Page
```

The layout acts as the root template for all dashboard views.

---

# Shared Partials

## head.php

Contains:

* Title
* Meta tags
* Stylesheets
* Global scripts

Location:

```text
dashboard/partials/head.php
```

---

## header.php

Contains:

* Dashboard navigation
* User information
* Global actions

Location:

```text
dashboard/partials/header.php
```

---

## flash.php

Contains:

* Success messages
* Error messages
* Validation messages

Location:

```text
dashboard/partials/flash.php
```

---

## footer.php

Contains:

* Footer content
* Shared scripts
* Copyright

Location:

```text
dashboard/partials/footer.php
```

---

# Controller Responsibilities

Controllers should remain thin.

Controllers should:

* Validate requests
* Call services
* Load models
* Pass data to views

Controllers should not:

* Contain SQL
* Contain business logic
* Contain rendering logic

Good:

```php
$themes = $themeManager->getThemes();

return view(
    'dashboard/themes/index',
    [
        'themes' => $themes,
    ]
);
```

Bad:

```php
// large business logic
// filesystem manipulation
// complex calculations
```

inside controllers.

---

# Service Responsibilities

Business logic belongs inside services and libraries.

Examples:

```text
ThemeManager
SearchService
MetadataService
MetadataSchemaManager
SchemaValidator
```

Services should be reusable across:

* Controllers
* Commands
* Future APIs

The Metadata Schema System follows this principle by separating schema discovery, validation, and metadata processing from the dashboard views.

---

# Metadata Schema System

Emun uses JSON-based metadata schemas to define the metadata fields available for repository Items.

Schema definitions are separated into two locations:

```text
app/Schemas/          Built-in schemas (read-only)
writable/schemas/     Custom schemas
```

The schema system is separate from the Item Type system:

* `item_type` identifies the kind of repository object.
* `metadata_schema` identifies the schema used to describe its metadata.

These values serve different purposes and should not be treated as interchangeable.

The schema system provides metadata field definitions and validation. Dashboard forms are rendered from the selected schema.

For the full schema format, validation rules, CLI commands, and operational behavior, see:

```text
docs/metadata-schemas.md
```

---

# View Responsibilities

Views should only display data.

Views should not:

* Execute SQL
* Manipulate files
* Change application state

Views may:

* Render HTML
* Display data
* Render forms
* Render actions

---

# Dashboard View Structure

Recommended structure:

```text
app/Views/dashboard/
├── collections/
├── items/
├── files/
├── themes/
└── settings/
```

Each module owns its own view directory.

---

# Naming Conventions

Views:

```text
index.php
create.php
edit.php
show.php
```

Controllers:

```text
CollectionController
ItemController
FileController
ThemeController
```

Services:

```text
ThemeManager
SearchService
MetadataService
MetadataSchemaManager
```

Use predictable naming whenever possible.

---

# Form Rules

All dashboard forms must:

Use CSRF protection:

```php
<?= csrf_field() ?>
```

Use named routes:

```php
route_to(
    'themes.activate',
    $slug
)
```

Avoid hardcoded URLs.

---

# Output Escaping

User content must be escaped.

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

Use escaping by default.

---

# Navigation Rules

Dashboard navigation should always use route names.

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

---

# Theme Manager as Reference Module

The Theme Manager currently represents the most complete dashboard module.

It demonstrates:

* Routing
* Controllers
* Services
* Forms
* Flash messages
* File uploads
* Validation
* Asset publishing

Future modules should follow the same architectural patterns.

---

# Security Principles

Dashboard development follows:

## Authentication First

Dashboard pages require authenticated users.

---

## Authorization First

Sensitive actions should verify permissions.

Examples:

```text
Delete Theme
Delete File
Delete Collection
```

must not rely on UI restrictions alone.

---

## Validation First

Validate input before processing.

Examples:

```text
Theme Upload
File Upload
Slug Input
Route Parameters
Metadata Input
```

Invalid input should fail early.

---

# Future Dashboard Modules

Potential future modules:

```text
Activity Dashboard
Tag Manager
REST API Manager
Auto Update
```

The Metadata Schema System is already implemented and should not be listed as a planned module.

Future modules should follow the same dashboard architecture and layout contract.

No module should introduce a separate layout system.

---

# Dashboard Development Checklist

Before creating a new dashboard module, verify:

* Route names defined
* Authentication enabled
* Controller remains thin
* Business logic moved to services
* View extends dashboard/baseof
* CSRF protection enabled
* Output escaped
* Flash messages supported
* No hardcoded URLs

If all items pass, the module is compatible with the Emun Dashboard architecture.

---

# Summary

The Dashboard is the administrative foundation of Emun.

Core principles:

```text
Thin Controllers
        ↓
Reusable Services
        ↓
Simple Views
        ↓
Shared Layout
        ↓
Route Names
        ↓
Validation First
```

The Metadata Schema System extends Item metadata management without introducing a separate Dashboard module. Site Settings also provide configuration for public-facing features such as the Sitemap.

Following these principles ensures that all dashboard modules remain consistent, maintainable, and easy to extend as Emun continues to grow.