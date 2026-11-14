# Architecture

This document explains the core architecture and design principles behind Emun.

The goal of Emun is to provide a repository platform that remains simple, predictable, and easy to extend.

---

# Design Philosophy

Emun follows a simple philosophy:

> **Simple to start, flexible to grow.**

Many repository platforms become difficult to maintain because they introduce complexity too early.

Emun takes a different approach:

* Start with a small number of concepts.
* Keep the data model simple.
* Prefer convention over configuration.
* Allow growth without requiring architectural rewrites.

---

# Repository Model

The repository architecture is built around three core entities:

```text
Collection
    ↓
Item
    ↓
Files
```

This hierarchy is the foundation of the entire application.

---

## Collections

Collections organize repository content into logical groups.

Examples:

```text
Research Papers
Books
Government Documents
Archives
Reports
```

A collection may contain multiple items.

---

## Items

Items are the primary repository records.

Examples:

```text
Annual Report 2025
The Impact of AI on Education
Historical Archive Document
```

Items contain metadata and files.

Each item belongs to a collection.

---

## Files

Files represent the actual digital assets stored in the repository.

Examples:

```text
PDF
Image
Video
ZIP Archive
Office Document
```

An item may contain multiple files.

---

# Data Flow

The typical repository workflow is:

```text
Collection
    ↓
Create Item
    ↓
Attach Files
    ↓
Publish
    ↓
Public Discovery
```

This flow keeps repository management straightforward while supporting a wide variety of use cases.

---

# Public Repository Architecture

Emun separates repository management from public access.

```text
Dashboard
    ↓
Repository Data
    ↓
Public Repository
```

Administrators manage content through the Dashboard.

Visitors access content through public-facing pages.

---

# Public Routes

Default public routes:

```text
/
```

Repository homepage.

```text
/collections/{slug}
```

Collection page.

```text
/items/{slug}
```

Repository item page.

```text
/search
```

Search interface.

```text
/download/{id}
```

File download endpoint.

---

# Theme Architecture

Emun uses a lightweight theme system inspired by static site generators and modern CMS platforms.

Theme source files are stored in:

```text
app/Views/themes/
```

Example:

```text
default/
├── theme.json
├── layout.php
├── home.php
├── page.php
├── section.php
├── search.php
├── partials/
└── assets/
```

---

# Theme Resolution

Emun resolves a requested template from the active theme using the theme view helper. The active theme must provide the requested template and a usable `layout.php`. The current implementation does not automatically fall back to the equivalent template in the bundled default theme.

See [Creating Your First Theme](themes/creating-theme.md) for the current template requirements and resolution behavior.

---

# Theme Asset Architecture

Theme templates remain outside the public web root.

Source:

```text
app/Views/themes/
```

Published assets:

```text
public/themes/
```

Example:

```text
app/Views/themes/default/assets/css/style.css
        ↓
public/themes/default/css/style.css
```

Only theme assets are published.

Theme templates remain private and inaccessible from the web.

---

# Theme Lifecycle

Theme activation follows a simple workflow:

```text
Activate Theme
        ↓
Publish Assets
        ↓
Remove Published Assets of Inactive Themes
        ↓
Save Active Theme
```

This ensures that only one theme's assets are publicly available at a time.

---

# Search Architecture

The search engine operates on repository content.

Search sources include:

* Item titles
* Item descriptions
* Collection names
* Metadata fields
* Public repository content

Search supports:

* Filtering
* Sorting
* Pagination

---

# Statistics Architecture

Emun tracks repository activity through dedicated counters.

Current counters:

```text
Views
Downloads
```

Future counters:

```text
Likes
Bookmarks
Activity Metrics
```

Counters are stored separately from repository content to keep item records lightweight.

---

# Authentication and Authorization

Emun uses CodeIgniter Shield for authentication and authorization. Dashboard routes require an authenticated session, and individual modules/actions are protected by named permissions.

The configured groups are:

- `superadmin` — complete site control
- `admin` — day-to-day administration
- `editor` — repository review and content management
- `author` — creates and manages own items
- `user` — basic dashboard and profile access

Permissions are declared centrally in `app/Config/AuthGroups.php` and mapped to groups. Examples include `items.view.all`, `items.view.own`, `items.edit.own`, `users.create`, `users.manage_roles`, `users.activate`, and `themes.manage`.

Item and file operations also apply ownership-aware checks. A user's group alone does not grant access to every record; the relevant permission and item ownership determine the allowed operation.

See [User Management and Account Activation](user-management.md) for the dashboard account lifecycle.

---

# Installation Architecture

Fresh installations use the browser-based Setup Wizard:

```text
Requirements
    ↓
Database Configuration
    ↓
Migrations and SystemSeeder
    ↓
First Super Administrator
    ↓
Installation Complete
```

The wizard delegates checks and operations to dedicated services. Installation state is tracked with `writable/installed.lock` and `writable/.installing`; `writable/.install-process.lock` prevents concurrent setup operations. Existing installations without a permanent marker are detected using the required core tables.

The permanent marker is created only after the first super administrator has been verified. The wizard does not send an activation email for this initial account; it is created active.

---

# Security Principles

Emun follows several security principles:

## Separation of Public and Private Resources

Templates:

```text
app/Views/
```

are never publicly accessible.

Only published assets are exposed:

```text
public/themes/
```

---

## Slug-Based Routing

Repository content is exposed using slugs instead of internal identifiers.

Example:

```text
/items/the-impact-of-ai-on-education
```

instead of:

```text
/items/123
```

---

## Validation First

Repository operations follow a validation-first approach.

Examples:

* Theme validation
* Metadata validation
* Upload validation
* Route parameter validation
* Permission checks and ownership validation
* One-time, expiring account activation tokens

Invalid input is rejected before processing.

---

# Future Architecture

Planned components include:

```text
REST API
Advanced Metadata Profiles
Full Text Search
Auto Update
Tag System
Activity Dashboard
```

These features will extend Emun while preserving the core repository model:

```text
Collection
    ↓
Item
    ↓
Files
```

The simplicity of this model is the foundation that allows Emun to remain lightweight while supporting future growth.
