# Backup and Restore Procedure

This guide describes a manual backup and recovery procedure for a self-hosted Emun installation. It covers the database and uploaded repository files, which must be preserved together.

Emun does not currently provide a built-in automated backup or restore interface. The procedures below are for a Linux server. Database commands are provided separately for MySQL/MariaDB and PostgreSQL. Install the client utilities for the database server in use, along with `tar`. Adapt paths, database names, and account permissions to the hosting environment.

## 1. What Must Be Backed Up

An Emun backup is more than a database dump. The database stores item/file metadata, the storage disk name, and a relative path. The actual file contents may be stored on the local filesystem or in an S3-compatible bucket. Back up every storage backend referenced by the database.

Back up these resources:

| Resource | Why it matters | Required |
|---|---|---|
| Complete Emun database | Users, Shield identities, groups, permissions, collections, items, file records, settings, counters, and other application data | Yes |
| `writable/uploads/` | Actual objects for file records stored on the local disk | If local-disk records exist |
| Configured S3 bucket and prefix | Actual objects for file records whose `disk` is `s3` | If S3-disk records exist |
| `public/uploads/thumbnails/` | Generated public delivery copies; can be rebuilt from master thumbnails | Optional; regenerate after restore |
| `public/uploads/site/` | Logo, favicon set, and Open Graph image uploaded in [Site Settings](site-settings.md). Master files that no command can regenerate | If any were uploaded |
| Production `.env` | Database connection, base URL, SMTP settings, and other deployment secrets | Yes, store securely and separately |
| Custom theme source in `app/Views/themes/` | Theme templates and custom theme files that are not part of the deployed release | If custom themes are used |
| Custom deployment files | Hosting-specific configuration or files maintained outside Git | If applicable |
| `writable/installed.lock` | Permanent marker that tells Emun the installation has completed | Preserve for a full-server recovery |

The repository's `.gitignore` excludes uploaded files and non-default themes from Git. Do not assume that a Git clone or release archive contains user uploads or custom themes.

The generated assets under `public/themes/` may be recreated by the theme publishing/activation process, but retaining a copy can make recovery easier. Public thumbnail copies under `public/uploads/thumbnails/` are also generated delivery files; the authoritative thumbnail is the master file recorded in `item_files` on its configured storage disk. Rebuild the public copies after restore with `php spark thumbnails:sync`. The authoritative custom theme source should be backed up.

In contrast, `public/uploads/site/` is not a delivery copy. It holds the only copy of the site logo, favicon set, and Open Graph image, and it is stored outside the storage disks, so back it up together with the database.

Do not treat cache, sessions, debug toolbar data, or temporary installation process locks as repository content. Do not restore stale `writable/.installing` or `writable/.install-process.lock` files as part of a normal recovery.

## 2. Prepare a Backup Location

Use storage outside the application directory and, preferably, outside the hosting account. Restrict access because database dumps, uploaded documents, and environment files may contain confidential information.

Example variables for a Linux shell:

```bash
APP_ROOT="/var/www/emun"
BACKUP_ROOT="/var/backups/emun"
DB_NAME="emun_production"
DB_USER="emun_backup"
DATE="$(date +%Y%m%d-%H%M%S)"

mkdir -p "$BACKUP_ROOT/$DATE"
chmod 700 "$BACKUP_ROOT" "$BACKUP_ROOT/$DATE"
```

Replace the example paths and database values with the real deployment settings. The database user must have sufficient read privileges for the tables and objects being backed up.

Avoid placing backup archives inside `public/` or any directory served directly by the web server.

## 3. Make a Consistent Backup

### 3.1 Quiesce application writes

For the most reliable backup, put the site into a maintenance window or otherwise prevent users and background jobs from changing repository data while the database and upload directory are being captured.

This matters because the database and filesystem are separate resources. A database dump taken at one moment and an upload archive taken later can describe different states. For example, a file record may be included in the database dump while its file has not yet been copied, or a file may be copied without the corresponding database record.

If writes cannot be paused, use a backup/snapshot strategy that provides a coordinated point-in-time view of both the database and filesystem. A database transaction alone cannot make a filesystem archive atomic with the database dump.

### 3.2 Dump the complete database

For MySQL or MariaDB:

```bash
mysqldump \
  --user="$DB_USER" \
  --password \
  --single-transaction \
  --quick \
  --hex-blob \
  --routines \
  --triggers \
  "$DB_NAME" | gzip > "$BACKUP_ROOT/$DATE/database.sql.gz"
```

The command prompts for the database password. Do not put the password directly in the command or commit it to a script.

Notes:

- `--single-transaction` provides a consistent snapshot for transactional tables such as InnoDB. It does not make non-transactional tables consistent and does not protect against concurrent schema changes.
- Keep application writes and schema changes paused during the backup window.
- The dump includes the Emun tables and Shield tables in the selected database.
- If the database uses events or other server-level objects, review whether your environment requires additional backup options and privileges.

Check that the dump was created and is not empty:

```bash
test -s "$BACKUP_ROOT/$DATE/database.sql.gz"
gzip -t "$BACKUP_ROOT/$DATE/database.sql.gz"
```

For PostgreSQL:

```bash
DB_HOST="localhost"
DB_PORT="5432"

pg_dump \
  --host="$DB_HOST" \
  --port="$DB_PORT" \
  --username="$DB_USER" \
  --format=custom \
  --no-owner \
  --no-acl \
  --file="$BACKUP_ROOT/$DATE/database.dump" \
  "$DB_NAME"
```

The command prompts for the PostgreSQL database password when required. Do not put the password directly in the command or commit it to a script.

Verify the dump:

```bash
test -s "$BACKUP_ROOT/$DATE/database.dump"
pg_restore --list "$BACKUP_ROOT/$DATE/database.dump" >/dev/null
```
The custom-format dump can be restored using pg_restore. It contains the selected database's objects and data, not PostgreSQL server roles or other cluster-wide configuration. Preserve any required roles and permissions separately.


### 3.3 Archive uploaded files

Capture the complete upload directory while writes remain paused:

```bash
tar -czf "$BACKUP_ROOT/$DATE/uploads.tar.gz" \
  -C "$APP_ROOT/writable" uploads
```

Verify the archive:

```bash
test -s "$BACKUP_ROOT/$DATE/uploads.tar.gz"
tar -tzf "$BACKUP_ROOT/$DATE/uploads.tar.gz" >/dev/null
```

This archive captures only files on the local disk. It does not back up S3 objects. If any `item_files.disk` values refer to `s3`, create a matching backup or snapshot of the configured bucket and prefix using the storage provider's supported process. Preserve object keys exactly because the database stores the relative path for each file.

Also archive the site assets (logo, favicon set, and Open Graph image) if the directory exists. They are not stored on a storage disk:

```bash
if [ -d "$APP_ROOT/public/uploads/site" ]; then
  tar -czf "$BACKUP_ROOT/$DATE/site-assets.tar.gz" \
    -C "$APP_ROOT/public/uploads" site
fi
```

### 3.4 Preserve installation marker and custom themes

For a complete server recovery, preserve the installation marker:

```bash
if [ -f "$APP_ROOT/writable/installed.lock" ]; then
  cp -p "$APP_ROOT/writable/installed.lock" "$BACKUP_ROOT/$DATE/installed.lock"
fi
```

If the installation marker is absent in a legacy installation, do not create one manually as part of backup. Preserve the installation's existing state and follow the recovery procedure appropriate to that installation.

If custom themes are used, archive their source files:

```bash
if [ -d "$APP_ROOT/app/Views/themes" ]; then
  tar -czf "$BACKUP_ROOT/$DATE/themes-source.tar.gz" \
    -C "$APP_ROOT/app/Views" themes
fi
```

This directory can include the bundled default theme and custom themes. Review the archive contents before storing it.

If you choose to preserve published theme assets as well:

```bash
if [ -d "$APP_ROOT/public/themes" ]; then
  tar -czf "$BACKUP_ROOT/$DATE/themes-published.tar.gz" \
    -C "$APP_ROOT/public" themes
fi
```

Published assets are useful as a recovery convenience; the theme source is the important editable copy.

### 3.5 Preserve the production environment file securely

The production `.env` file contains secrets. Store it separately from ordinary web-accessible files and protect it with encryption and restricted access.

For example, make a restricted copy for a controlled backup process:

```bash
install -m 600 "$APP_ROOT/.env" "$BACKUP_ROOT/$DATE/production.env"
```

This example creates an unencrypted copy. The backup destination must therefore be encrypted storage or protected by an approved encryption process. Do not email this file or place it in a public/shared folder.

### 3.6 Record backup contents and checksums

Create checksums for the backup artifacts.

For MySQL/MariaDB:

```bash
cd "$BACKUP_ROOT/$DATE"
sha256sum database.sql.gz uploads.tar.gz > SHA256SUMS
```
For PostgreSQL:

```bash
cd "$BACKUP_ROOT/$DATE"
sha256sum database.dump uploads.tar.gz > SHA256SUMS
```

Add any optional theme archives, `site-assets.tar.gz`, and marker files to the checksum list if they exist. Store a copy of the checksum file with the backup.

The backup is not complete until every expected artifact has been created, validated, and copied to the intended protected backup destination.

## 4. Backup Retention and Storage

Recommended operational practices:

1. Keep multiple recovery points rather than overwriting the only backup.
2. Keep at least one copy outside the production hosting account.
3. Encrypt backups at rest and in transit.
4. Restrict access to backup files and decryption keys.
5. Define a retention period based on the repository's activity and recovery requirements.
6. Monitor backup jobs and alert on failures.
7. Periodically restore a backup to a separate test environment.

A backup job that has not been tested by restoring it should not be treated as a proven recovery plan.

## 5. Restore Prerequisites

Before restoring:

- Confirm the target server has a compatible PHP version, required extensions, and support for the database driver used by the source installation (MySQL/MariaDB or PostgreSQL).
- Deploy the matching Emun application release and its Composer dependencies.
- Have the correct production `.env` file and database credentials available.
- Confirm that the target database is the intended database. A restore overwrites its contents.
- Ensure enough disk space is available for the database dump and upload archive.
- Verify the backup checksums before extracting or importing.
- Stop application writes for the full recovery operation.

Do not run the Installation Wizard over an existing production database as a restore method. Restoring is not a fresh installation.

## 6. Restore the Database and Files

The following sequence assumes a Linux server and a full backup archive created by the procedure above. Select the database-specific restore commands that match the source installation. Do not restore a MySQL/MariaDB dump into PostgreSQL or a PostgreSQL dump into MySQL/MariaDB.

### 6.1 Put the application offline

Enable the hosting provider's maintenance mode or block user access at the web server/load balancer. Stop scheduled jobs or workers that can write to Emun data.

Keep the application offline until the database and filesystem have both been restored and verified.

### 6.2 Verify the backup

From the backup directory:

```bash
sha256sum -c SHA256SUMS
tar -tzf uploads.tar.gz >/dev/null

# MySQL / MariaDB
gzip -t database.sql.gz

# PostgreSQL
pg_restore --list database.dump >/dev/null
```

Do not proceed if a checksum or archive validation fails. Locate another valid backup.

### 6.3 Prepare the target database

Create an empty database using a character set and collation compatible with the source installation. Use the database name and connection details expected by the restored `.env`.

Example only:

For MySQL/MariaDB:

```sql
CREATE DATABASE emun_production
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_general_ci;
```

If the database already exists, take a separate backup before replacing its contents. Do not import into a database that contains unrelated application data.

For PostgreSQL, create an empty database owned by the intended application database user:

```bash
createdb \
  --host="localhost" \
  --port="5432" \
  --username="postgres" \
  "emun_production"
```

Use the actual PostgreSQL administrator account, database name, and ownership policy for the target environment. The application database user must have the privileges required by Emun migrations and runtime operations.


### 6.4 Import the database dump

For MySQL/MariaDB:

```bash
gunzip -c database.sql.gz | mysql \
  --user="emun_restore" \
  --password \
  "emun_production"
```

For PostgreSQL:

```bash
pg_restore \
  --host="localhost" \
  --port="5432" \
  --username="postgres" \
  --dbname="emun_production" \
  --no-owner \
  --no-acl \
  --clean \
  --if-exists \
  database.dump
```

Enter the database password when prompted. Use the actual database account and database name for the target environment.

The PostgreSQL restore command assumes the target database has already been created. The `--clean --if-exists` options remove existing objects included in the dump before recreating them. Use this only with the intended empty or replaceable target database.

Check the import exit status and inspect the database/server logs if it fails. Do not bring the application online with a partially imported database.

### 6.5 Restore uploaded files

Make sure the target application is still offline. Preserve or move aside the existing uploads directory before extraction if it contains files that must not be lost.

From the backup directory:

```bash
mkdir -p "$APP_ROOT/writable"
tar -xzf uploads.tar.gz -C "$APP_ROOT/writable"
```

The resulting path must be:

```text
$APP_ROOT/writable/uploads/
```

This restores only the local storage disk. If the database contains records whose `disk` is `s3`, restore the corresponding S3 bucket/prefix using the provider's supported process and preserve all object keys. Do not extract `uploads.tar.gz` into `public/` or change the relative directory structure.

If `site-assets.tar.gz` exists, restore the site assets. Unlike `uploads.tar.gz`, this archive belongs in `public/uploads/`:

```bash
if [ -f site-assets.tar.gz ]; then
  mkdir -p "$APP_ROOT/public/uploads"
  tar -xzf site-assets.tar.gz -C "$APP_ROOT/public/uploads"
fi
```

The resulting path must be `$APP_ROOT/public/uploads/site/`. The site settings in the database refer to these files by relative path (for example `uploads/site/logo-ab12cd34.png`), so keep the directory structure unchanged.

### 6.6 Restore custom themes and installation marker

If the backup contains `themes-source.tar.gz`, restore it to the application root:

```bash
tar -xzf themes-source.tar.gz -C "$APP_ROOT/app/Views"
```

Only do this when the archive is known to contain the expected `themes/` directory and the deployed release should use those theme sources. Review existing files before overwriting them.

If a marker was captured from the original installation, restore it:

```bash
if [ -f installed.lock ]; then
  install -m 640 installed.lock "$APP_ROOT/writable/installed.lock"
fi
```

Do not restore stale `.installing` or `.install-process.lock` files. Do not create a marker if the source installation did not have one. Emun uses the permanent marker as the primary installed-state indicator.

If published theme assets were archived, they can be restored to `public/themes/` as a convenience. Otherwise, use the application's theme activation/publishing workflow to publish assets from the restored theme source.

### 6.7 Restore the production environment

Restore the protected production environment file to the application root:

```bash
install -m 640 production.env "$APP_ROOT/.env"
```

Set ownership and permissions according to the hosting provider's recommendations. The PHP process needs to read `.env`; it should not be broadly readable by other hosting users.

Review the restored values before enabling the site. If the target host, database name, credentials, domain, or SMTP provider changed, update those values deliberately. Confirm `app.baseURL` matches the target canonical URL and that the database settings point to the restored database.

## 7. Permissions After Restore

The extraction or copy process may result in ownership and permissions that differ from the target server. Set them according to the hosting provider's PHP/web-server user model.

At minimum:

- PHP must be able to read uploaded files.
- PHP must be able to write new uploads and required runtime data under `writable/`.
- PHP must be able to write `public/uploads/site/` so administrators can upload site assets again.
- The web server must not expose `writable/` or the project root directly.
- The production `.env` file must remain private.
- Application source and Composer dependencies should not be writable by ordinary web requests.

Do not blindly run recursive `chmod 777` or change ownership to a guessed user. Use the actual PHP-FPM/web-server account and hosting guidance.

## 8. Post-Restore Verification

Before reopening the application, verify all of the following:

### Database and application

- [ ] The application connects to the restored database.
- [ ] Expected Emun tables and Shield authentication tables exist.
- [ ] Existing users can sign in.
- [ ] Group membership and permissions are intact.
- [ ] Collections and item records appear as expected.
- [ ] Item metadata, descriptions, and publication status are intact.

### Uploaded files

- [ ] The restored `writable/uploads/` directory exists.
- [ ] A sample original file exists at the relative path recorded in `item_files.path`.
- [ ] A sample attachment can be viewed or downloaded through the application.
- [ ] A sample thumbnail loads where available.
- [ ] File sizes and SHA-256 checksums match the database records for sampled files.
- [ ] Files from every configured disk referenced by `item_files.disk` can be retrieved.
- [ ] Public thumbnail delivery copies can be rebuilt with `php spark thumbnails:sync`.
- [ ] The logo, favicon, and Open Graph image configured in Site Settings load, and their files exist in `public/uploads/site/`.

A database dump and upload archive can both be valid while still belonging to different points in time. If file records point to missing files, or files exist without matching records, keep the site offline and restore a coordinated backup set.

### Site and services

- [ ] The public homepage, collection pages, item pages, and search work.
- [ ] Dashboard login and permission-protected actions work.
- [ ] The active theme renders correctly and its assets load.
- [ ] SMTP configuration is correct and a controlled test email can be delivered.
- [ ] HTTPS and the canonical base URL are correct.
- [ ] Application, PHP, database, and web-server logs show no recurring restore errors.

Only reopen the application after the database and filesystem have passed verification.

## 9. Recovery Scenarios and Important Warnings

### Database restored but uploads were not restored

Item and file records may exist while their physical files are missing. Restore the matching upload archive from the same backup point. Do not delete file records merely to hide missing files until the recovery options have been assessed.

### Uploads restored but database was not restored

The filesystem may contain files that have no matching records in the database. Restore the matching database dump from the same backup point. Do not assume every file in the upload directory is safe to delete.

### Application code updated after the backup

Restore the application release compatible with the database state, then follow the project's documented migration/update procedure. A database backup does not include application source code or Composer dependencies.

### Production domain or server changed

Review `.env`, HTTPS configuration, trusted proxy settings, filesystem permissions, SMTP settings, and any hosting-specific configuration. Do not copy old host-specific values blindly.

### Installation marker is missing

Do not create `writable/installed.lock` just to bypass the setup redirect. First confirm that the database and application are a valid completed installation. Restore the original marker if it was part of the backup. For legacy installations without a marker, use the application's existing legacy-installation detection behavior.

### Site assets were not restored

The site settings in the database keep the paths of the uploaded logo, favicon, and Open Graph image. If `public/uploads/site/` is missing, Emun ignores those paths and shows the theme's default images, so the site keeps working. Restore `public/uploads/site/` from the same backup point, or upload the images again in **Dashboard → Settings**.

### Backup archive is corrupt or incomplete

Do not overwrite the production database or upload directory with an unverified backup. Select another verified recovery point and repeat the validation.

## 10. Restore Drill

Perform a restore drill periodically in a separate staging environment:

1. Provision a separate database and application directory.
2. Restore a selected database dump and matching upload archive.
3. Restore the corresponding environment configuration with staging-specific credentials and URL.
4. Verify login, permissions, item pages, file downloads, thumbnails, and themes.
5. Record the time required and any missing steps.
6. Correct the backup procedure before relying on it for production recovery.

Never test a restore by overwriting the live production database or uploads directory.

---

## Related Documentation

- [Installation Guide](instalation.md)
- [Deployment and Production Configuration](deployment.md)
- [Architecture](architecture.md)
- [User Management and Account Activation](user-management.md)
