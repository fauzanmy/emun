# Getting Started

Welcome to Emun.

**Emun** is a lightweight digital repository platform built with CodeIgniter 4. It provides a simple way to manage collections, repository items, digital files, metadata, public discovery, and customizable themes.

The project follows a simple philosophy:

> **Simple to start, flexible to grow.**

Whether you are building an academic repository, digital library, government archive, research collection, or document management system, Emun provides a solid foundation while remaining easy to understand and extend.

---

# What is Emun?

Emun is designed around a simple repository model:

```text
Collection
    ↓
Item
    ↓
Files
```

For example:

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

This structure makes repository content easy to organize, search, and manage.

---

# Core Concepts

## Collections

Collections are used to organize repository content into logical groups.

Examples:

```text
Research Papers
Books
Government Documents
Archives
Reports
```

Collections may contain multiple repository items.

---

## Items

Items are the primary records stored in the repository.

Examples:

```text
The Impact of AI on Education
Annual Financial Report 2025
Historical Archive Document
```

Each item belongs to a collection and can contain metadata and files.

---

## Files

Files are attached to items.

Examples:

```text
PDF
Images
Videos
ZIP Archives
Office Documents
```

An item may contain multiple files.

---

# Public Repository

Emun automatically provides public-facing repository pages.

Default routes:

| Route                 | Description         |
| --------------------- | ------------------- |
| `/`                   | Repository homepage |
| `/collections/{slug}` | Collection page     |
| `/items/{slug}`       | Item detail page    |
| `/search`             | Search page         |
| `/download/{id}`      | File download       |
| `/items/{slug}/files/{fileId}/{name}.pdf` | Item PDF (citation) |

These pages can be customized through the theme system.

---

# Theme System

Emun includes a lightweight frontend theme system.

Themes are stored in:

```text
app/Views/themes/
```

Each theme may provide custom templates, assets, screenshots, and metadata.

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

Themes can be installed, activated, and managed directly from the Dashboard.

---

# Dashboard

The Dashboard is the administration area of Emun.

Current modules include:

```text
Dashboard
Profile
Collections
Items
Files
Users
Settings
Themes
```

These modules allow administrators to manage repository content without modifying source code.

---

# Authentication and Authorization

Emun uses CodeIgniter Shield for authentication and permission-based authorization. Dashboard access is controlled by granular permissions rather than relying only on a user's group name.

The built-in groups are:

- `superadmin`
- `admin`
- `editor`
- `author`
- `user`

Users created from Dashboard → Users are initially inactive. Emun sends an account activation email; the user must confirm the link before signing in. Administrators with the `users.activate` permission can resend an activation email for pending accounts.

The first super administrator is created during the installation wizard and is active immediately.

See [User Management and Account Activation](user-management.md) for details.

---

# Search Engine

Emun includes a built-in search engine capable of searching:

* Item titles
* Item descriptions
* Collection names
* JSON metadata
* Public repository content

Search results support filtering, sorting, and pagination.

---

# Statistics

Emun tracks repository activity through built-in counters.

Currently supported:

* View Counter
* Download Counter
* Likes

Future versions will include:

* Activity Dashboard

---

# Technology Stack

Emun is built using modern PHP technologies:

* PHP 8.2+
* CodeIgniter 4.7+
* CodeIgniter Shield
* MySQL / MariaDB
* PHPUnit

---

# Next Steps

After installing Emun, the recommended reading order is:

1. Installation
2. Repository Architecture
3. Collections
4. Items
5. Files
6. Theme System
7. Theme Development

These documents will help you understand both repository management and theme customization.

---

# Project Philosophy

Emun aims to remain simple, predictable, and developer-friendly.

The project intentionally avoids unnecessary complexity while providing enough flexibility for real-world repository applications.

The goal is not to become a large enterprise platform, but to provide a clean and extensible repository system that can grow with your needs.
