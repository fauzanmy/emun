# Installation

This guide explains how to install Emun on a local development environment or a self-hosted server using the built-in Installation Wizard.

## Requirements

### PHP

- PHP 8.2 or newer
- Required extensions:
  - `intl`
  - `mbstring`
  - `mysqli` (MySQL/MariaDB) or `pgsql` (PostgreSQL)
  - `fileinfo`
  - `json`

Recommended extensions:

- `gd` (with PNG, JPEG, and WebP support) for thumbnail generation and for uploading the site logo, favicon, and Open Graph image in [Site Settings](site-settings.md). Without it, those uploads are refused with an error message and the theme's default images are used.
- `zip` for ZIP-based theme installation

The wizard checks the required PHP version and extensions, the writable directory, and whether the `.env` file (or application root) can be updated.

### Database

Emun supports:

- MySQL 8+ through the CodeIgniter `MySQLi` driver.
- MariaDB 10.5+ through the CodeIgniter `MySQLi` driver.
- PostgreSQL through the CodeIgniter `Postgre` driver.

The corresponding PHP database extensions must be enabled.

The Installation Wizard requires at least one of `mysqli` and `pgsql`. Only the extension of the selected database is needed; `pdo_pgsql` is not used.

### Web server

Apache, Nginx, and LiteSpeed can be used. Configure the document root to point to Emun's `public/` directory. For local development, the CodeIgniter development server can be used.

## 1. Download Emun

Clone the repository:

```bash
git clone https://github.com/fauzanmy/emun.git
cd emun
```

Install PHP dependencies:

```bash
composer install
```

## 2. Prepare the Environment

Create the environment file:

Linux / macOS:

```bash
cp env .env
```

Windows PowerShell:

```powershell
Copy-Item env .env
```

Do not manually enter database credentials for a fresh installation. The installation wizard collects and writes the database connection settings to `.env`.

## 3. Set Directory Permissions

The PHP process must be able to:

- Write to the `writable/` directory.
- Write the `.env` file, or the project root directory if `.env` does not exist.

The installer stores its installation state in `writable/`. Ensure the web server can create and update files there.

Image uploads from the Dashboard are written beneath `public/uploads/`:

- `public/uploads/site/` for the logo, favicon, and Open Graph image uploaded in Site Settings.
- `public/uploads/thumbnails/` for public thumbnails (local disk).

PHP must be able to create and write these directories. If the web server user cannot write to `public/`, create `public/uploads/` in advance with the correct ownership.

## 4. Open the Installation Wizard

Do this right after the files are online: until the installation is complete, anyone who can reach the site can open the wizard. Restrict access to the site first if you cannot finish the installation immediately.

Open the application URL in a browser. The wizard is available under:

```text
/setup
```

The wizard guides you through these steps:

1. **Welcome** — introduction to the installation process.
2. **Requirements** — checks PHP version, required extensions, writable directory, and environment-file access.
3. **Database** — enter the database host, database name, username, password, and port; the wizard tests the connection before saving the configuration.
4. **Migration** — runs pending migrations from the application and registered packages, then runs `SystemSeeder`.
5. **Administrator** — creates the first active account and assigns it to the `superadmin` group.
6. **Complete** — confirms that installation has finished.

After the database configuration is saved, the wizard redirects to a new request so CodeIgniter loads the updated `.env` settings.

## 5. Sign In

When the wizard displays the completion page, open:

```text
/login
```

Sign in using the super administrator credentials created during setup.

The first administrator created by the wizard is already active. Email activation is used for additional user accounts created later from Dashboard → Users.

## Installation State and Protection

The installer uses files in `writable/` to track and protect the installation process:

| File | Purpose |
|---|---|
| `installed.lock` | Permanent marker indicating that installation is complete |
| `.installing` | Indicates that an installation has started but is not yet complete |
| `.install-process.lock` | Coordinates installation operations and prevents concurrent setup processes |

The permanent installation marker takes precedence. If it exists, Emun considers the application installed. If an installation is in progress, legacy database detection is skipped. Existing installations without a marker are detected using the required core tables for backward compatibility.

The setup process uses an exclusive process lock to prevent simultaneous installation operations. The permanent marker is written only after the administrator account has been verified. The browser session that starts the installation also receives a cryptographically random installation token. Migration and administrator setup requests must present the matching session token, so a different browser session cannot take over an installation already in progress.

Do not manually delete these files from a working installation. Removing the permanent marker can cause the application to treat the installation as incomplete or invoke legacy detection.

## Demo Data (Development Only)

Demo data is optional and intended for development or evaluation. Do not run demo seeders on a production repository.

For a development database, use the project's documented seeder only after reviewing the data it creates:

```bash
php spark db:seed DatabaseSeeder
```

## Troubleshooting

### Database connection fails

Check the selected database server and its connection settings:

- MySQL/MariaDB: verify the host, port (default `3306`), database name, username, and password.
- PostgreSQL: verify the host, port (default `5432`), database name, username, and password.

Ensure the selected database service is running, the corresponding PHP extension is enabled, and the database user has permission to create and modify tables.

### Requirements check fails

Install or enable the missing PHP extension. The `gd` and `zip` extensions are recommended by the wizard; the required checks must pass before continuing.

### Environment file cannot be saved

Ensure that `.env` is writable by the PHP process. If the file does not exist, the project root directory must be writable so the installer can create it.

### Writable directory error

Ensure `writable/` exists and is writable by the PHP process, including permission to create the installation marker files.

### Migration fails

Check the application log in `writable/logs/`, confirm that the configured database is supported and accessible, and verify that the database user has the required privileges. The wizard displays a general error while detailed exception information is written to the log.

## After Installation

Continue with:

1. [Getting Started](getting-started.md)
2. [Architecture](architecture.md)
3. [User Management and Account Activation](user-management.md)
4. [Site Settings](site-settings.md)
5. [Creating a Theme](themes/creating-theme.md)
