# Emun

**Simple Cloud Repository**

Emun is a lightweight digital repository platform built with CodeIgniter 4. It provides a simple way to manage collections, repository items, digital files, metadata, public discovery, and customizable themes.

The project follows a philosophy:

> **Simple to start, flexible to grow.**

Emun can be used for:

- Academic repositories
- Institutional repositories
- Digital libraries
- Government archives
- Research collections
- Document repositories

---

## Features

### Repository Management

- Collection management
- Item management
- File management
- JSON metadata support
- ULID-based item identification
- Automatic slug generation
- Soft delete support

### Public Repository

- Public collection pages
- Public item pages
- Public file downloads
- Repository homepage
- Search interface

### Search Engine

- Global repository search
- Collection filtering
- Sorting support
- Metadata search
- Case-insensitive JSON metadata search
- Pagination

### Statistics

- View counter
- Download counter
- Like counter (database ready)

### Authentication & Authorization

Powered by **CodeIgniter Shield 1.4.1** with permission-based access control.

Supported groups:

- `superadmin`
- `admin`
- `editor`
- `author`
- `user`

Includes profile management, user management, granular permissions, and item ownership checks.

### User Management

- Create user accounts from the dashboard
- Assign roles according to the current user's permissions
- Send account activation emails
- Resend activation emails for pending accounts
- Show active and pending activation status
- Keep accounts inactive until their activation link is confirmed

### Theme System

- Hugo-inspired template architecture
- Ghost-inspired theme resolver
- Theme validation
- Theme Manager
- Theme Package Installer
- Theme Screenshot Preview
- Theme Metadata Support
- Active Theme Configuration
- Asset Publishing System
- Default Theme Fallback

---

## Technology Stack

- **PHP** 8.2+
- **CodeIgniter** 4.7.5
- **CodeIgniter Shield** 1.4.1
- **MySQL** / **MariaDB**
- **PHPUnit** 10

---

## Installation

Clone the repository:

```bash
git clone https://github.com/fauzanmy/emun.git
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

Configure database in `.env`:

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
Load demo data:

```bash
php spark db:seed DatabaseSeeder
```

Start development server:

```bash
php spark serve
```

Open in browser:

```
http://localhost:8080
```

---

## Architecture

### Repository Structure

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

### Public Routes

| Route                 | Description         |
| --------------------- | ------------------- |
| `/`                   | Repository homepage |
| `/collections/{slug}` | Collection page     |
| `/items/{slug}`       | Item detail page    |
| `/search`             | Search page         |
| `/download/{id}`      | File download       |

### Database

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

---

## Dashboard Modules

### Collections

Manage repository collections.

Features:

- Create
- Edit
- Delete
- Nested collections
- Visibility control

### Items

Manage repository records.

Features:

- Create
- Edit
- Publish
- Archive
- Metadata support

### Files

Manage repository files.

Features:

- Upload
- Download
- Preview
- Metadata editing
- SHA-256 checksum

### Users and Profile

Manage dashboard accounts and personal profile information.

Features:

- User listing and search
- Create users with permission-controlled role assignment
- Email account activation and resend workflow
- Active and pending activation status
- Profile and password management

### Settings

Manage repository configuration.

Features:

- Site title
- Tagline
- Description
- Logo
- Favicon

---

## Theme System

Emun uses a lightweight theme system inspired by Hugo and Ghost.

### Theme Structure

```text
app/Views/themes/
└── default/
    ├── theme.json
    ├── layout.php
    ├── home.php
    ├── page.php
    ├── section.php
    ├── search.php
    ├── partials/
    │   ├── header.php
    │   ├── footer.php
    │   └── menu.php
    └── assets/
        ├── css/
        ├── js/
        ├── images/
        └── fonts/
```

### Template Mapping

| Route                 | Template      |
| --------------------- | ------------- |
| `/`                   | `home.php`    |
| `/collections/{slug}` | `section.php` |
| `/items/{slug}`       | `page.php`    |
| `/search`             | `search.php`  |

### Theme Philosophy

> **Simple to start, flexible to grow.**

A valid theme only requires:

```text
mytheme/
├── theme.json
└── layout.php
```

Minimal `theme.json`:

```json
{
    "name": "My Theme",
    "version": "1.0.0"
}
```

Everything else is optional. As a theme grows, it can provide more specialized templates:

```text
themes/mytheme/
├── layout.php
├── home.php
├── page.php
├── section.php
├── search.php
└── partials/
```

### Theme Manager

Features:

- Theme discovery
- Theme activation
- Theme installation from ZIP packages
- Theme deletion
- Theme screenshot preview
- Theme metadata display
- Asset publishing

Activation workflow:

```text
Activate Theme
        ↓
Publish Assets
        ↓
Remove Published Assets of Inactive Themes
        ↓
Save Active Theme
```

### Theme Package Installer

Minimal ZIP structure:

```text
academic.zip
└── academic/
    ├── theme.json
    └── layout.php
```

Optional files:

```text
academic/
├── assets/
├── home.php
├── page.php
├── section.php
├── search.php
├── partials/
└── screenshot.png
```

### Creating Your First Theme

**1. Create the theme structure**

```text
academic/
├── theme.json
└── layout.php
```

**2. Create theme metadata**

```json
{
    "name": "Academic Theme",
    "version": "1.0.0"
}
```

**3. Install the theme**

Open **Dashboard → Themes → Install Theme**.

Upload `academic.zip`, then activate the theme from Theme Manager.

Your custom theme is now active.

### Theme Asset Publishing

Theme templates remain outside the public web root:

```text
app/Views/themes/
```

Only theme assets are published to:

```text
public/themes/
```

Example:

```text
app/Views/themes/default/assets/css/style.css
        ↓
public/themes/default/css/style.css
```

This keeps template source files private while allowing frontend assets to be served efficiently.

---

## Roadmap

### Completed

- [x] Collection Module
- [x] Item Module
- [x] File Module
- [x] Public Repository
- [x] View Counter
- [x] Download Counter
- [x] Search Engine
- [x] Search Filter & Sorting
- [x] Theme System
- [x] Theme Manager
- [x] Theme Package Installer
- [x] Theme Screenshot Preview
- [x] Theme Metadata Support
- [x] Permission-Based Authorization
- [x] User Management
- [x] Email Account Activation
- [x] Browser-Based Installation Wizard

### Planned

- [ ] Auto Update (GitHub Release Based)
- [ ] REST API
- [ ] Advanced Metadata Profiles
- [ ] Full Text Search
- [ ] Tag System UI
- [ ] Like System UI
- [ ] Activity Dashboard

### Auto Update

Emun is planned to support automatic updates directly from GitHub Releases.

The update system will:

- Check the latest available release
- Compare installed and available versions
- Download release packages from GitHub
- Apply updates from the dashboard
- Run database migrations automatically when required

The goal is to provide a WordPress-like update experience while keeping deployment simple and self-hosted.

---

## License

MIT License.
