# Emun

**Simple Cloud Repository**

Emun is a lightweight digital repository platform built with CodeIgniter 4. It provides a simple way to manage collections, repository items, digital files, metadata, public discovery, and customizable themes.

The project follows a philosophy:

> **Simple to start, flexible to grow.**

Emun can be used for:

* Academic repositories
* Institutional repositories
* Digital libraries
* Government archives
* Research collections
* Document repositories

---

# Features

## Repository Management

* Collection management
* Item management
* File management
* JSON metadata support
* ULID-based item identification
* Automatic slug generation
* Soft delete support

## Public Repository

* Public collection pages
* Public item pages
* Public file downloads
* Repository homepage
* Search interface

## Search Engine

* Global repository search
* Collection filtering
* Sorting support
* Metadata search
* Case-insensitive JSON metadata search
* Pagination

## Statistics

* View counter
* Download counter
* Like counter (database ready)

## Authentication & Authorization

Powered by CodeIgniter Shield.

Supported groups:

* superadmin
* admin
* developer
* user
* beta

## Theme System

* Hugo-inspired template architecture
* Ghost-inspired theme resolver
* Theme validation
* Resolver chain support
* No cross-theme fallback
* Active theme configuration

---

# Technology Stack

* PHP 8.2+
* CodeIgniter 4.7+
* CodeIgniter Shield 1.3+
* MySQL / MariaDB
* PHPUnit 10

---

# Repository Architecture

```text
Collection
    ↓
Item
    ↓
Files
```

Example:

```text
Research Papers
    ↓
The Impact of AI on Education
    ↓
PDF
Thumbnail
Preview
Attachments
```

---

# Public Routes

| Route                 | Description         |
| --------------------- | ------------------- |
| `/`                   | Repository homepage |
| `/collections/{slug}` | Collection page     |
| `/items/{slug}`       | Item detail page    |
| `/search`             | Search page         |
| `/download/{id}`      | File download       |

---

# Theme System

Emun uses a lightweight theme system inspired by Hugo and Ghost.

Theme structure:

```text
themes/
└── default/
    ├── layout.php
    │
    ├── home.php
    ├── page.php
    ├── section.php
    ├── search.php
    │
    └── partials/
        ├── header.php
        ├── footer.php
        └── menu.php
```

Template mapping:

| Route                 | Template    |
| --------------------- | ----------- |
| `/`                   | home.php    |
| `/collections/{slug}` | section.php |
| `/items/{slug}`       | page.php    |
| `/search`             | search.php  |

---

# Theme Philosophy

Emun follows a simple principle:

> **Simple to start, flexible to grow.**

A valid theme only requires:

```text
themes/mytheme/
└── layout.php
```

Everything else is optional.

As a theme grows, it can provide more specialized templates:

```text
themes/mytheme/
├── layout.php
├── home.php
├── page.php
├── section.php
├── search.php
└── partials/
```

---

# Theme Resolver Chain

Emun does not use cross-theme fallback.

Instead it uses a resolver chain inside the active theme.

Example:

```text
page.php
    ↓
layout.php
```

Resolution order:

```text
page.php
    ↓
layout.php
```

```text
section.php
    ↓
layout.php
```

```text
search.php
    ↓
layout.php
```

```text
home.php
    ↓
layout.php
```

If both the requested template and layout are missing, Emun throws a theme validation error.

This prevents mixed layouts from different themes.

---

# Creating Your First Theme

Create a new theme:

```text
themes/academic/
└── layout.php
```

Activate it:

```php
public string $theme = 'academic';
```

Done.

Your custom theme is now active.

---

# Dashboard Modules

## Collections

Manage repository collections.

Features:

* Create
* Edit
* Delete
* Nested collections
* Visibility control

## Items

Manage repository records.

Features:

* Create
* Edit
* Publish
* Archive
* Metadata support

## Files

Manage repository files.

Features:

* Upload
* Download
* Preview
* Metadata editing
* SHA-256 checksum

## Settings

Manage repository configuration.

Features:

* Site title
* Tagline
* Description
* Logo
* Favicon

---

# Database

Main tables:

```text
collections
items
item_files
item_counters
item_events
item_likes
tags
item_tags
activity_logs
```

# Installation

Clone the repository:

```bash
git clone https://github.com/<your-org>/emun.git
cd emun
```

Install PHP dependencies:

```bash
composer install
```

Create environment file:

```bash
cp env .env
```

Windows PowerShell:

```powershell
Copy-Item env .env
```

Configure database:

```ini
CI_ENVIRONMENT = development
app.baseURL = 'http://localhost:8080/'

database.default.hostname = localhost
database.default.database = emun
database.default.username = root
database.default.password =
database.default.DBDriver = MySQLi
```

Run migrations:

```bash
php spark migrate --all
```

Start development server:

```bash
php spark serve
```

Open:

```text
http://localhost:8080
```

# Roadmap

Completed:

* Collection Module
* Item Module
* File Module
* Public Repository
* View Counter
* Download Counter
* Search Engine
* Search Filter & Sorting
* Theme System
* Theme Resolver Chain

Planned:

* Theme Manager
* Auto Update (GitHub Release Based)
* REST API
* Advanced Metadata Profiles
* Full Text Search
* Tag System UI
* Like System UI
* Activity Dashboard

### Auto Update

Emun is planned to support automatic updates directly from GitHub Releases.

The update system will:

* Check the latest available release
* Compare installed and available versions
* Download release packages from GitHub
* Apply updates from the dashboard
* Run database migrations automatically when required

The goal is to provide a WordPress-like update experience while keeping deployment simple and self-hosted.

---

# License

MIT License.
