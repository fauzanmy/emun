# Deployment and Production Configuration

This guide covers production deployment and operational configuration for a self-hosted Emun installation. It complements the [Installation Guide](instalation.md), which describes the browser-based first-install wizard.

## 1. Prepare the Hosting Environment

Emun currently requires:

- PHP 8.2 or newer.
- PHP extensions: `intl`, `mbstring`, `mysqli`, `pgsql`, `fileinfo`, and `json`.
- One supported database server:
  - MySQL 8+.
  - MariaDB 10.5+.
  - PostgreSQL.
- A web server configured to serve the application's `public/` directory.
- Composer dependencies installed from the repository's `composer.lock`.

Emun supports the CodeIgniter `MySQLi` driver for MySQL/MariaDB and the `Postgre` driver for PostgreSQL.

Both `mysqli` and `pgsql` are listed because the current Installation Wizard requirements checker requires the `mysqli` extension even when PostgreSQL is selected. The selected database driver must also have its corresponding PHP extension enabled.

Recommended PHP extensions:

- `gd` (with PNG, JPEG, and WebP support) for thumbnail generation and for the logo, favicon, and Open Graph image uploads in [Site Settings](site-settings.md).
- `zip` for installing theme ZIP packages.

Check the PHP configuration used by the web server, not only the command-line PHP binary. Shared hosting can use different PHP versions and extension sets for CLI and web requests.

## 2. Deploy the Application

1. Upload or clone the Emun source code to the hosting account.
2. Install production dependencies:

   ```bash
   composer install --no-dev --optimize-autoloader
   ```

3. Create the environment file:

   ```bash
   cp env .env
   ```

   If the hosting file manager is used, copy the `env` template and rename the copy to `.env`.

4. Configure the web server's document root to point to the Emun `public/` directory.

   Do not point the public web root to the project root. The application source, `.env`, vendor files, and writable data must remain outside direct public access.

5. Ensure the PHP process can write to `writable/` and, during first installation, can write the `.env` file or its parent directory.

6. Open the application domain and complete the [Installation Wizard](instalation.md).

Do not upload a development `.env` file containing local database or SMTP credentials. Keep production secrets specific to the target hosting environment.

## 3. Configure Production Environment

The Installation Wizard writes these settings when it saves the database connection:

- `CI_ENVIRONMENT = production`
- `app.baseURL`
- `database.default.hostname`
- `database.default.database`
- `database.default.username`
- `database.default.password`
- `database.default.DBDriver`
- `database.default.port`

The selected database driver is:

- `MySQLi` for MySQL or MariaDB.
- `Postgre` for PostgreSQL.

The wizard uses port `3306` as the default for MySQL/MariaDB and `5432` for PostgreSQL.

After installation, review `.env` and set the production URL to the canonical HTTPS address. CodeIgniter's base URL convention includes a trailing slash.

Example:

```ini
CI_ENVIRONMENT = production
app.baseURL = "https://repository.example.com/"

database.default.DBDebug = false
```

Use the actual domain and database details for the deployment. Do not copy example credentials into production.

Keep `.env` outside the public web root, restrict filesystem access, and never commit it to Git. Do not paste database passwords, SMTP passwords, or encryption keys into issue reports or support messages.

## 4. Enable HTTPS

Install and verify a valid TLS certificate for the production domain before enabling HTTPS enforcement.

Set:

```ini
app.baseURL = "https://repository.example.com/"
app.forceGlobalSecureRequests = true
```

Emun registers CodeIgniter's `forcehttps` filter as a required before filter. The application configuration can therefore redirect HTTP requests to HTTPS.

If TLS terminates at a reverse proxy or hosting load balancer, list the proxy's own addresses in `.env`, so the setting survives application updates:

```ini
app.trustedProxies = "10.0.1.200, 192.168.5.0/24"
# Optional, this is the default:
app.trustedProxyHeader = "X-Forwarded-For"
```

The proxy must send that header and `X-Forwarded-Proto`. List only the actual proxy addresses: never use `0.0.0.0/0`, which lets any client forge its IP address. Configure this before enabling `app.forceGlobalSecureRequests`, otherwise HTTPS requests redirect in a loop.

Cookies get the `Secure` flag when `app.baseURL` starts with `https://`.

After enabling HTTPS, verify:

- The homepage and dashboard load over HTTPS.
- Login and logout work.
- Activation links in emails use HTTPS.
- No page loads required assets over plain HTTP.
- HTTP requests redirect to the canonical HTTPS URL.

Do not enable HSTS or add custom proxy trust rules without understanding the hosting provider's TLS setup.

## 5. Configure Email Delivery (SMTP)

Emun uses CodeIgniter's Email service to send account activation messages. Configure a real SMTP provider before creating dashboard users who need activation emails.

Add the provider's values to `.env`. Example for an SMTP service using STARTTLS:

```ini
email.fromEmail = "no-reply@example.com"
email.fromName = "Emun Repository"
email.protocol = "smtp"
email.SMTPHost = "smtp.example.com"
email.SMTPPort = 587
email.SMTPTimeout = 10
email.SMTPKeepAlive = false
email.SMTPCrypto = "tls"
email.SMTPAuthMethod = "login"
email.SMTPUser = "smtp-user"
email.SMTPPass = "replace-with-provider-password"
```

Replace every example value with the credentials and connection settings supplied by the email provider. Some providers use different ports or encryption modes; follow the provider's instructions.

Operational notes:

- Use a sender address authorized by the SMTP provider and your domain.
- Configure the domain's SPF, DKIM, and DMARC records according to the email provider's guidance.
- Keep SMTP credentials private in `.env`.
- Send a test message and verify delivery before inviting users.
- Check the application logs and SMTP provider logs when delivery fails.

If an activation email cannot be delivered, the new account remains inactive. After fixing SMTP, an administrator with the `users.activate` permission can resend the activation email from **Dashboard → Users**. A resend replaces the previous activation token.

See [User Management and Account Activation](user-management.md) for the full activation lifecycle.

## 6. Configure Upload Limits and Storage

Emun supports two storage disks:

- `local` — the default disk; stores files beneath `writable/uploads/`.
- `s3` — an S3-compatible object storage bucket.

The selected default disk is configured with `STORAGE_DEFAULT`. Each file record also stores its own disk name and relative path, so changing the default affects new uploads and does not migrate existing files.

For complete setup instructions and all supported S3 settings, see [Storage and File Management](storage.md).

### Local storage

When using the local disk, files are organized by detected MIME category and year/month beneath `writable/uploads/`. Keep this directory outside the public web root, writable by PHP, and large enough for the repository's uploads.

### S3-compatible storage

When using the S3 disk, configure the bucket, region, and credentials in `.env`. An endpoint and path-style addressing can be configured for compatible providers. Keep credentials private and grant the application only the bucket permissions it needs.

### Upload limits

The current uploader accepts files up to **100 MiB per file** and the batch upload interface accepts up to **20 files per batch**.

Configure PHP and the web server so their limits do not reject a request before Emun can validate it. Review at least:

- `upload_max_filesize` — must allow the intended individual file size.
- `post_max_size` — must be larger than the total request payload for a batch.
- `max_file_uploads` — must allow the intended number of files in a batch.
- `max_execution_time` and `max_input_time` — should be suitable for the hosting environment and expected upload duration.

For example, a hosting configuration might start with:

```ini
upload_max_filesize = 100M
post_max_size = 2100M
max_file_uploads = 20
max_execution_time = 300
max_input_time = 300
```

These are example PHP values, not a universal requirement. The host may impose lower request-body, storage, execution-time, or account quota limits. Confirm the effective limits with the hosting provider and test realistic uploads.

The `gd` extension is recommended for automatic thumbnail generation for supported raster images. Thumbnail generation failure does not invalidate the original upload. Public thumbnails of the local disk are written beneath `public/uploads/thumbnails/`; PHP must be able to create, update, and remove files in that directory.

### Site assets

The logo, favicon, and Open Graph image uploaded in [Site Settings](site-settings.md) are stored in `public/uploads/site/`. They are not stored on a storage disk and are not affected by `STORAGE_DEFAULT`. Their size limits are 2 MiB (logo and favicon) and 5 MiB (Open Graph image). `upload_max_filesize` must allow these sizes; PHP's default of 2M is too small for the Open Graph limit. PHP needs GD to process them; without it, the upload is refused and the theme's default images remain in use.

## 7. File and Directory Permissions

Grant the PHP process only the access it needs:

| Path | Required access |
|---|---|
| `writable/` | Read/write; create directories and files |
| `writable/uploads/` | Read/write when the local storage disk is enabled |
| `public/uploads/thumbnails/` | Read by the web server; PHP needs write access for public thumbnails |
| `public/uploads/site/` | Read by the web server; PHP needs write access for assets uploaded in Site Settings. Must persist across deployments |
| `writable/logs/` | Write application logs |
| `.env` | Read at runtime; write only when installation or controlled configuration changes require it |
| Application source and `vendor/` | Read-only at runtime in normal production operation |
| `public/` | Read access for the web server; write only where a specific deployment process requires it |

Avoid setting permissions such as `777` recursively. Use the hosting provider's recommended ownership and group permissions. Do not make `.env`, `app/`, `vendor/`, or `writable/` directly accessible over HTTP.

## 8. Installation Lock Files

The installer uses these files inside `writable/`:

| File | Purpose |
|---|---|
| `installed.lock` | Marks a completed installation |
| `.installing` | Marks an installation in progress |
| `.install-process.lock` | Coordinates installation operations |

After successful setup, Emun recognizes the permanent marker and redirects requests to setup routes back to the application. The setup wizard is not intended to be rerun as an upgrade mechanism.

Do not delete `installed.lock` from a live installation. Do not remove or edit installation markers as a routine troubleshooting step. For recovery, first take a backup and inspect the application and database state.

## 9. Database and Backup Strategy

A production backup must include the database and every configured storage disk that contains files referenced by `item_files`. Backing up only the database is insufficient because it stores the disk name and relative path for each physical object.

At minimum, include:

- The complete Emun database, including Shield authentication and identity tables.
- The complete local upload directory `writable/uploads/` when local-disk records exist.
- The site asset directory `public/uploads/site/` (logo, favicon, Open Graph image).
- The configured S3 bucket/prefix when S3-disk records exist; use the storage provider's backup, replication, or object-versioning facilities.
- The production `.env` file, stored separately and encrypted or otherwise access-restricted because it contains secrets.
- Any custom theme source files under `app/Views/themes/` that are not tracked in the deployed release.
- Any other deployment-specific files or configuration maintained outside Git.

Recommended practice:

1. Schedule database and file backups at a frequency appropriate for repository activity.
2. Keep copies outside the hosting account or on separate storage.
3. Restrict access to backup archives.
4. Retain multiple recovery points.
5. Test restoration periodically on a separate environment.
6. Back up before deploying code changes or running migrations.

`public/uploads/thumbnails/` holds the public thumbnail objects of the local disk and must be backed up together with `writable/uploads/`. `public/uploads/site/` also contains master files that no command can regenerate, so it must always be part of the backup. The current application documentation does not describe a built-in automated backup/restore workflow. Use your hosting provider's backup facility or a separately managed backup process.

## 10. Deployment and Update Checklist

Before making a release available to users:

- [ ] Review the release notes and source changes.
- [ ] Back up the database, `writable/uploads/`, and `public/uploads/site/`.
- [ ] Keep `public/uploads/site/` when syncing the release (exclude it from any `--delete` synchronization).
- [ ] Preserve the production `.env` file.
- [ ] Deploy the release without exposing the project root.
- [ ] Install dependencies from the committed lock file when dependencies change.
- [ ] Run database migrations using the release's documented procedure when required.
- [ ] Verify the canonical HTTPS URL and redirects.
- [ ] Verify SMTP delivery and account activation.
- [ ] Test login, dashboard permissions, public item pages, file preview, and downloads.
- [ ] Test a representative file upload and confirm its stored file can be retrieved.
- [ ] Check application logs for errors after deployment.

Do not run demo seeders on a production repository.

## 11. Post-Deployment Verification

Use this checklist after a fresh installation or deployment:

| Area | Verification |
|---|---|
| Public site | Homepage, collection, item detail, and search pages load |
| Authentication | Superadmin can sign in and sign out |
| Authorization | Dashboard menus and protected routes respect permissions |
| Users | A newly created user remains pending until activation |
| Email | Activation email arrives and its link uses HTTPS |
| Activation | Confirmation activates the account; the user can then sign in |
| Uploads | Allowed file uploads are stored and downloadable |
| Thumbnails | Supported image uploads generate thumbnails when GD is available |
| Themes | Active theme and published assets load correctly |
| Site Settings | Dashboard → Settings saves; uploaded logo and favicon appear; the `og:image` URL uses the canonical HTTPS address from `app.baseURL` |
| HTTPS | HTTP redirects to the canonical HTTPS URL |
| Page cache | As a guest, a second request to the homepage or an item returns `X-Emun-Cache: HIT` and no `Set-Cookie` header (`curl -s -D - -o /dev/null https://example.com/`; a HEAD request such as `curl -I` is never cached) |
| Logs | No recurring PHP, database, mail, or file-system errors |

### Guest page cache

Public pages (home, collections, tags, items) are cached for guests for `guestPageCacheTtl` seconds (`app/Config/Emun.php`, default `300`; `0` disables it). Signed-in users always get a fresh page. Any change to items, collections, tags, files or settings clears the cache automatically. To clear it by hand, for example after editing data directly in the database, run:

```bash
php spark cache:clear
```

Item views are counted by a small script on the item page (`POST /items/{id}/view`), at most once per browser per day and throttled per IP address. On other loads the script reads the current view and like counts with `POST /items/{id}/counts`. Likes are counted once per signed-in user, or once per IP address for guests (`POST /items/{id}/like`).

## 12. Troubleshooting

### The installer cannot write `.env`

Check that the PHP process can write the existing `.env` file. If it does not exist, the project root directory must be writable during installation.

### Uploads fail despite the application limit

Check PHP's `upload_max_filesize`, `post_max_size`, and `max_file_uploads`, plus web-server request-body limits and hosting quotas. The smallest active limit can reject the request before Emun receives it.

### Files upload but cannot be viewed or downloaded

Check that the files exist under `writable/uploads/`, the PHP process can read them, and the database file records point to the correct relative paths. Do not expose the uploads directory as a public static directory.

### The logo, favicon, or Open Graph image cannot be uploaded

Check that the PHP GD extension is enabled (with WebP support for WebP files), that `public/uploads/site/` is writable by the PHP process, and that `upload_max_filesize` and `post_max_size` allow the file. The error message shown in Dashboard → Settings states which validation failed.

### Activation emails are not delivered

Verify SMTP host, port, encryption mode, username, password, sender address, outbound SMTP access, and provider delivery logs. Correct the settings and resend the activation email from the Users page.

### HTTPS redirects loop behind a proxy

Check the hosting provider's TLS termination configuration and configure trusted proxy IPs only when required. Ensure the application receives the correct HTTPS/proxy information; do not trust arbitrary forwarded headers.

### The site shows errors after deployment

Check `writable/logs/`, PHP/web-server error logs, database connectivity, file permissions, and whether the deployed dependencies match `composer.lock`. Do not expose stack traces or debug output to visitors.

---

## Related Documentation

- [Installation Guide](instalation.md)
- [Getting Started](getting-started.md)
- [Architecture](architecture.md)
- [User Management and Account Activation](user-management.md)
- [Creating Your First Theme](themes/creating-theme.md)
