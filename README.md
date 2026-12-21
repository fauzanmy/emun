<p align="center">
  <a href="https://emun.web.id/">
    <img src="docs/assets/emun-logo.svg" alt="Emun logo" width="96" height="96">
  </a>
</p>

# Emun

**Simple Cloud Repository**

Emun is a lightweight digital repository platform built with [CodeIgniter 4](https://github.com/codeigniter4/CodeIgniter4) and [CodeIgniter Shield](https://github.com/codeigniter4/shield).

It provides a simple way to manage collections, repository items, digital files, metadata, public discovery, and customizable themes.

The project follows a philosophy:

> **Simple to start, flexible to grow.**

Emun can be used for:

- Academic repositories
- Institutional repositories
- Digital libraries
- Government archives
- Research collections
- Document repositories

## Website and Demo

- **Website:** [emun.web.id](https://emun.web.id/) (Bahasa Indonesia) · [emun.web.id/en](https://emun.web.id/en/) (English)
- **Demo:** [emun.gui.my.id](https://emun.gui.my.id/): a preview of the public repository pages. Logging in is not available.

---

## Features

### Repository Management

- Collection management with nested collections
- Item management
- Shared Tag catalogue and Item tagging
- Digital file management with local and S3-compatible storage
- Automatic responsive image generation with configurable Small, Medium, and Large sizes
- File metadata and SHA-256 checksum support
- JSON-based metadata storage
- Schema-driven metadata fields
- Built-in and custom metadata schemas
- Metadata validation and preservation
- ULID-based Item identification
- Automatic slug generation
- Soft delete support

### Public Repository

- Public repository homepage
- Public collection pages
- Public Tag pages
- Public Item detail pages
- Public file downloads
- Search interface
- XML Sitemap generation
- Configurable search-engine indexing preference

### Search Engine

- Global repository search
- Collection filtering
- Sorting support
- Metadata search
- Tag-name search
- Case-insensitive JSON metadata search
- Pagination

### Statistics

- View counter
- Download counter
- Like counter (database ready)

### Authentication & Authorization

Powered by **CodeIgniter Shield 1.5.0** with permission-based access control.

Supported groups:

- `superadmin`
- `admin`
- `editor`
- `author`
- `user`

Includes granular permissions and Item ownership checks.

### User Management

- Create user accounts from the Dashboard
- Assign roles according to the current user's permissions
- Send account activation emails
- Resend activation emails for pending accounts
- Display active and pending activation status
- Keep accounts inactive until their activation link is confirmed
- Profile and password management

### Theme System

- Hugo-inspired template architecture
- Ghost-inspired theme resolver
- Theme validation and metadata
- Theme Manager
- ZIP-based theme installation
- Theme screenshot preview
- Asset publishing system
- Default theme fallback

### Site Settings

- Site identity configuration
- Registration settings
- Footer information
- Social media links
- Homepage display settings
- SEO configuration
- Analytics and tracking configuration
- Logo, favicon, and Open Graph image management

---

## Technology Stack

- **PHP** 8.2+
- **CodeIgniter** 4.7.6
- **CodeIgniter Shield** 1.5.0
- **MySQL** 8+ / **MariaDB** 10.5+
- **PostgreSQL** (supported through CodeIgniter's Postgre driver)
- **PHPUnit** 10

---

## Installation

### 1. Clone the Repository

```bash
git clone https://github.com/fauzanmy/emun.git
cd emun
```

### 2. Install PHP Dependencies

```bash
composer install
```

### 3. Create Environment File

Linux and macOS:

```bash
cp env .env
```

Windows PowerShell:

```powershell
Copy-Item env .env
```

### 4. Configure Environment

Edit `.env` and configure the application and database:

```ini
CI_ENVIRONMENT = development
app.baseURL = 'http://localhost:8080/'
```

Choose one database configuration.

MySQL / MariaDB:

```ini
database.default.hostname = localhost
database.default.database = emun
database.default.username = root
database.default.password =
database.default.DBDriver = MySQLi
database.default.port = 3306
```

PostgreSQL:

```ini
database.default.hostname = localhost
database.default.database = emun
database.default.username = postgres
database.default.password =
database.default.DBDriver = Postgre
database.default.port = 5432
```

### 5. Run Database Migrations

```bash
php spark migrate --all
```

### 6. Load Demo Data (Optional)

```bash
php spark db:seed DatabaseSeeder
```

### 7. Start Development Server

```bash
php spark serve
```

Open the application:

```text
http://localhost:8080
```

---

## Development and Production Build Workflow

Emun uses Composer to manage PHP dependencies for development and production environments.

### Development Environment

Install all dependencies, including development dependencies:

```bash
composer install
```

Development dependencies include tools such as:

- PHPUnit for unit testing
- Faker for generating test data
- vfsStream for filesystem testing

### Unit Testing

Run the complete test suite using Composer:

```bash
composer test
```

You can also run PHPUnit directly:

```bash
vendor/bin/phpunit
```

For individual suites, use `composer test:unit`, `composer test:integration`, or `composer test:feature`.

### Release Version and Production Build

Before preparing a release, update the application version in:

```text
app/Config/Emun.php
```

For this release, the version declaration is:

```php
public string $version = '0.7.2';
```

The version in `Emun.php` must match the Git release tag and the version passed to the build script.

The production build is generated from a local Git tag, not from the current working directory. Commit all intended source, documentation, and build-script changes first, then create the matching tag and run:

```bash
git tag -a v0.7.2 -m "Release v0.7.2"
./build-zip.sh 0.7.2
```

The build script exports the tagged commit, installs production dependencies in a temporary staging directory, prepares clean runtime directories, creates the ZIP archive, and verifies its integrity. Uncommitted, ignored, and untracked files are not included.

Do not run `composer install --no-dev` in the development working copy before building. The build script installs production dependencies inside its staging directory, leaving the development `vendor/` directory unchanged.

For the complete release checklist and build details, see [Release Process](docs/release.md).

### Production Package

The generated files are stored in the `dist/` directory. For version 0.7.2:

```text
dist/
├── emun-0.7.2.zip
└── emun-0.7.2.zip.sha256
```

The ZIP archive contains a single top-level `emun/` directory:

```text
emun/
├── app/
├── public/
├── vendor/
├── writable/
├── spark
├── composer.json
├── composer.lock
└── ...
```

The package excludes development-related files and directories, including:

- `.git/`
- `.github/`
- `.vscode/`
- `.idea/`
- `node_modules/`
- `docs/`
- `tests/`
- `build/`
- `builds`
- `app/Views/themes/default/src/`
- `app/Views/dashboard/src/`
- `.env` and `.env.*`
- `.gitignore`
- `.gitattributes`
- `package.json`
- `pnpm-lock.yaml`
- `phpunit.xml.dist`
- `build-zip.sh`

The build prepares these runtime directories under `writable/`:

```text
writable/
├── cache/
├── debugbar/
├── logs/
├── session/
├── uploads/
└── schemas/
```

Only safe directory placeholders are copied into the package. Runtime data, uploaded files, sessions, logs, caches, and custom metadata schema definitions are not included.

Custom metadata schemas are installation-specific data stored under:

```text
writable/schemas/
```

Keep this directory and its contents when deploying or updating an existing installation. Do not replace installation-specific custom schemas with application defaults.

### Returning to Development

After creating a production package, the local `vendor/` directory contains production dependencies only.

To restore development dependencies, run:

```bash
composer install
```

Composer will install the development dependencies defined in `composer.json` and recorded in `composer.lock`.

### Deployment

1. Upload the generated ZIP archive to your hosting account.
2. Extract the archive. It will create an `emun/` directory.
3. Keep the application directory outside the web document root whenever possible.
4. Configure the web document root or front controller to point to `emun/public/index.php`.
5. Configure the `.env` file for the production environment.
6. Ensure the `writable/` directory is writable by the PHP process.
7. Complete the installation using the Emun Installation Wizard.

---

## Architecture

### Repository Structure

Emun uses a simple repository hierarchy:

```text
Collection
    ↓
Item
    ↓
Files
    ↓
Metadata
```

Example:

```text
Research Papers
    ↓
The Impact of AI on Education
    ↓
Original
Thumbnail
Attachments
    ↓
Metadata
```

### Item Type and Metadata Schema

Emun separates the digital object type from the metadata structure.

| Field | Purpose | Example |
|---|---|---|
| `item_type` | Identifies the digital object | `document`, `image`, `audio`, `video`, `dataset` |
| `metadata_schema` | Selects the metadata definition | `general` |

`item_type` is defined in `Config\ItemTypes::$types`.

`metadata_schema` is resolved from JSON schema files.

The two fields are independent. An Item Type does not determine or replace its metadata schema.

### Metadata Schema Storage

Emun uses a hybrid file-based metadata schema architecture:

```text
app/Schemas/
    Built-in schemas

writable/schemas/
    Custom schemas
```

Built-in schemas are distributed with the application and are read-only.

Custom schemas belong to the installation and can be maintained independently of application updates.

The schema definitions are not stored in a database table. Item metadata values remain stored as JSON in the `items.metadata` column, while the selected schema key is stored in `items.metadata_schema`.

The built-in `general` schema provides common metadata fields. Additional schemas can be added through custom JSON definitions.

See [Metadata Schema System](docs/metadata-schemas.md) for schema structure, field types, validation, storage behavior, CLI commands, and custom schema management.

### Public Routes

| Route | Description |
|---|---|
| `/` | Repository homepage |
| `/collections/{slug}` | Collection page |
| `/tags/{slug}` | Public Tag page |
| `/items/{slug}` | Item detail page |
| `/search` | Search page |
| `/download/{id}` | File download |

### XML Sitemap and robots.txt

Emun generates XML sitemaps to help search engine crawlers discover publicly accessible repository content.

The sitemap endpoints are:

| Route | Description |
|---|---|
| `/sitemap.xml` | Sitemap index that lists the child sitemaps |
| `/sitemap-pages.xml` | Static repository pages, including the homepage |
| `/sitemap-collections.xml` | Public collections |
| `/sitemap-tags.xml` | Tags with publicly accessible Items |
| `/sitemap-items-1.xml`, `/sitemap-items-2.xml`, etc. | Public Items, split into files containing up to 2,000 URLs each |

The Item sitemap is automatically divided into numbered files when the number of public Items requires more than one sitemap. The sitemap index lists the generated child sitemaps, so search engines only need to be given the URL of `/sitemap.xml`.

#### Configure robots.txt

Emun keeps the default CodeIgniter `public/robots.txt` file. It does not contain a hardcoded sitemap URL because each Emun installation can use a different domain or base path.

To let search engines discover the sitemap, add a `Sitemap` directive to the `robots.txt` served by your website:

```text
User-agent: *
Disallow:

Sitemap: https://your-domain.example/sitemap.xml
```

Replace `https://your-domain.example/sitemap.xml` with the absolute sitemap URL of your own Emun installation. Do not use the Emun project website's domain unless that is the domain where your repository is actually hosted.

For example, an Emun installation at `https://repository.example.org` should declare:

```text
Sitemap: https://repository.example.org/sitemap.xml
```

If Emun is installed in a subdirectory, include that path in the sitemap URL, for example:

```text
Sitemap: https://example.org/repository/sitemap.xml
```

A `robots.txt` file is read from the root of its host. If Emun is installed in a subdirectory, add the sitemap directive to the `robots.txt` served from the host's root rather than relying on a file inside the application subdirectory.

Only the sitemap index needs to be declared in `robots.txt`. The index points crawlers to the pages, collection, Tag, and Item sitemap files.

For the complete technical reference, including sitemap contents, public-record filters, caching, last-modification dates, and deployment notes, see [XML Sitemap documentation](docs/sitemap.md).

### Database

Main application tables:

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

File storage uses the configured local or S3-compatible disk. File records keep the disk and relative path used for each stored object.

#### Responsive Image Variants

Emun generates three image variants for uploaded images:

| Variant | Default dimensions | Filename suffix | Default behavior |
|---|---:|---|---|
| Small | 150 × 150 px | `-s` | Center crop |
| Medium | 480 × 480 px | `-m` | Preserve aspect ratio |
| Large | 1024 × 1024 px | `-l` | Preserve aspect ratio |

The width and height of each variant can be changed in **Dashboard → Settings → Images**. The variant names and filename suffixes are fixed. Each variant can also be enabled or disabled independently.

Thumbnail files are stored by upload year and month. On the local disk public thumbnails go under `public/uploads/thumbnails/`; other thumbnails stay under `writable/uploads/thumbnails/`:

```text
public/uploads/thumbnails/
└── 2026/
    └── 12/
        ├── {hash}-s.webp
        ├── {hash}-m.webp
        └── {hash}-l.webp
```

A random hash distinguishes each asset; file names carry no item identifier. The suffix identifies the image size: `s` for Small, `m` for Medium, and `l` for Large. The file extension reflects the generated image format.

Changes to image dimensions apply to newly created thumbnails. Existing thumbnails are not regenerated when settings change.

See [Storage and File Management](docs/storage.md) for configuration, thumbnail behavior, and backup considerations.

---

## Dashboard Modules

### Collections

Manage repository collections.

Features:

- Create and edit collections
- Delete collections
- Nested collections
- Visibility control

### Items

Manage repository records.

Features:

- Create and edit Items
- Publish and archive Items
- Select Item Type independently from metadata schema
- Schema-driven metadata management
- Built-in and custom metadata schemas
- Collection assignment
- Owner assignment and Item lock management, subject to permissions

### Files

Manage repository files.

Features:

- Upload and download
- File preview
- Metadata editing
- SHA-256 checksum
- Local and S3-compatible storage

### Users and Profile

Manage Dashboard accounts and personal profile information.

Features:

- User listing and search
- Create users with permission-controlled role assignment
- Email account activation and resend workflow
- Active and pending activation status
- Profile and password management

### Settings

Manage the identity, public presentation, SEO, and tracking configuration of the repository from **Dashboard → Settings**.

Settings are organized into these groups:

- **General / Site Identity:** site title, tagline, description, contact email, logo, and favicon.
- **Users & Registration:** enable or disable public account registration.
- **Footer:** footer information and copyright text.
- **Social Media:** links to supported social platforms.
- **Homepage:** control the search form, collections, and recent-items sections, including the recent-items limit.
- **Images:** configure the width and height of generated Small, Medium, and Large image variants.
- **SEO:** Open Graph image and search-engine indexing preference.
- **Analytics & Tracking:** trusted HTML tracking snippets.

Settings use the existing Settings storage and do not introduce a separate settings table. Access to groups is permission-controlled.

See [Site Settings documentation](docs/site-settings.md) for the complete settings reference, permissions, validation, asset handling, theme integration, and upgrade behavior.

---

## Theme System

Emun uses a lightweight theme system inspired by Hugo and Ghost.

### Theme Structure

Themes are stored in:

```text
app/Views/themes/
```

Example structure:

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

| Route | Template |
|---|---|
| `/` | `home.php` |
| `/collections/{slug}` | `section.php` |
| `/items/{slug}` | `page.php` |
| `/search` | `search.php` |

### Theme Requirements

A valid theme only requires two files:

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

Everything else is optional. Themes can provide specialized templates and assets as needed:

```text
mytheme/
├── theme.json
├── layout.php
├── home.php
├── page.php
├── section.php
├── search.php
├── partials/
└── assets/
```

### Theme Manager

Theme Manager provides:

- Theme discovery
- Theme activation
- Theme installation from ZIP packages
- Theme deletion
- Theme screenshot preview
- Theme metadata display
- Asset publishing

Theme activation workflow:

```text
Activate Theme
    ↓
Publish Assets
    ↓
Remove Published Assets of Inactive Themes
    ↓
Save Active Theme
```

### Creating and Installing a Theme

**1. Create the theme directory**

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

**3. Prepare the theme ZIP package**

The ZIP archive should contain a single top-level theme directory:

```text
academic.zip
└── academic/
    ├── theme.json
    ├── layout.php
    ├── home.php
    ├── page.php
    ├── section.php
    ├── search.php
    ├── partials/
    └── assets/
```

Only `theme.json` and `layout.php` are required. Other templates and assets are optional.

**4. Install the theme**

1. Open **Dashboard → Themes → Install Theme**.
2. Upload `academic.zip`.
3. Activate the theme from Theme Manager.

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

## Documentation

Additional technical documentation is available in the `docs/` directory.

| Document | Description |
|---|---|
| [Architecture](docs/architecture.md) | Application architecture and design |
| [Metadata Schema System](docs/metadata-schemas.md) | JSON metadata schemas, validation, storage, and CLI commands |
| [Site Settings](docs/site-settings.md) | Settings groups, permissions, validation, and asset handling |
| [XML Sitemap](docs/sitemap.md) | Sitemap endpoints, content filters, caching, and SEO behavior |
| [Tags](docs/tags.md) | Tag catalogue, permissions, Item assignment, public Tag pages, and search behavior |
| [Release Process](docs/release.md) | Versioning, tagged production builds, package contents, and release checklist |
| [Storage and File Management](docs/storage.md) | File storage configuration, disks, thumbnails, and backup considerations |
| [Dashboard Overview](docs/development/dashboard-overview.md) | Dashboard architecture and development principles |
| [Dashboard Controller Contracts](docs/development/dashboard-controller-contracts.md) | Controller-to-view data contracts |
| [Dashboard View Variables](docs/development/dashboard-view-variables.md) | Dashboard view variable reference |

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
- [x] Storage Abstraction (Local and S3-Compatible)
- [x] Automatic Image Thumbnails and Image Metadata
- [x] Media Library
- [x] Site Settings
- [x] XML Sitemap
- [x] Metadata Schema System
- [x] Tags System
- [x] Like System

### Planned

- [ ] Auto Update (GitHub Release Based)
- [ ] REST API
- [ ] Full Text Search
- [ ] Activity Dashboard

### Auto Update

Emun is planned to support automatic updates directly from GitHub Releases.

The update system will:

- Check the latest available release
- Compare installed and available versions
- Download release packages from GitHub
- Apply updates from the Dashboard
- Run database migrations automatically when required

The goal is to provide a WordPress-like update experience while keeping deployment simple and self-hosted.

---

## License

MIT License.