# Storage and File Management

This document describes the implemented file storage abstraction, the `item_files` record format, thumbnail generation, and public thumbnail delivery.

## 1. Storage architecture

Emun uses a storage abstraction so application code can read, write, inspect, and delete stored files without depending on a single filesystem implementation.

The current disks are:

| Disk | Driver | Root |
|---|---|---|
| `local` | Local filesystem | `writable/uploads/` |
| `s3` | S3-compatible object storage | Configured bucket and optional prefix |

The storage layer consists of:

- `StorageInterface` — common operations used by the application.
- `LocalStorage` — local filesystem implementation.
- `S3Storage` — S3-compatible implementation using Flysystem and the AWS SDK.
- `StorageManager` — resolves configured disks and provides the default disk.
- `Config\Storage` — reads storage settings from the environment.

New uploads use the disk selected by `STORAGE_DEFAULT`. Every `item_files` row stores its own `disk` and relative `path`. Reads and deletes use the disk recorded on that row, not whichever disk is currently the default.

Changing `STORAGE_DEFAULT` does not migrate existing files. Existing records continue to refer to their original disk and path. A migration between storage providers must copy the objects and update the corresponding records using a controlled migration procedure; do not move or rename stored objects manually.

Use `emun:media-migrate` for that procedure (see "Migrating between disks" below).

### Migrating between disks

`php spark emun:media-migrate --from local --to s3` copies every object that a row of `item_files` refers to on the source disk (originals, attachments, thumbnail variants, including soft-deleted items) to the target disk. It works in both directions (`--from s3 --to local` too).

| Option | Effect |
|---|---|
| (none) | Dry run. Lists what would be copied; nothing is written. |
| `--execute` | Copies each object, reads it back from the target and compares size and SHA-256. The source checksum is also compared with `item_files.checksum`. |
| `--switch` | Only with `--execute`. Sets `item_files.disk` to the target for every row whose objects are all verified. |
| `--list` | Prints one line per object. |

Properties:

- **Resumable.** An object that is already on the target with the same SHA-256 is skipped, so an interrupted run is simply started again.
- **Nothing is deleted.** The source objects stay in place. A manifest of verified objects is written to `writable/media-migrate/manifest-<date>.jsonl` (one JSON line per object: `from`, `to`, `path`, `size`, `sha256`) for the later cleanup.
- **A bad object blocks only its own rows.** A missing source object, a checksum or size that differs from the database, or a copy that cannot be verified is reported and the command exits with an error; the rows that depend on that object keep pointing at the source disk.
- **Paths never change**, so no URL or path rewriting is needed. Public thumbnails land in the public area of the target disk (S3: `<prefix>/thumbnails/…`, with the ACL when `S3_USE_ACL=true`); other thumbnails land in the protected area.
- Objects that no row refers to are not migrated.

Recommended order:

1. Configure the target disk in `.env` (for S3: bucket, region, credentials, `S3_PUBLIC_URL`).
2. `php spark emun:media-migrate --from local --to s3` and read the report.
3. `php spark emun:media-migrate --from local --to s3 --execute` (repeat until nothing fails). Visitors are not affected: the rows still point at the source.
4. Set `STORAGE_DEFAULT=s3` so new uploads and all thumbnails use the target disk (thumbnails are always read from the default disk).
5. `php spark emun:media-migrate --from local --to s3 --execute --switch` copies what was uploaded in the meantime and points the rows at the new disk.
6. Check the site and downloads. Remove the old objects only after that, using the manifest.


### Removing old objects

`emun:media-import` (v0.7.4 upgrade) and `emun:media-migrate` never delete anything; they write manifests of the objects they replaced or verified. When the site has been checked, remove the old objects:

```bash
php spark emun:media-cleanup             # dry run
php spark emun:media-cleanup --execute
```

Without `--manifest FILE` it reads every `.jsonl` file in `writable/media-import/` and `writable/media-migrate/`. An object is deleted only when no `item_files` row refers to it (by path or as a thumbnail variant) and, for a migration, when the copy on the target disk still has the SHA-256 recorded in the manifest. Everything else is kept and reported. The command can be repeated safely. Preview caches from v0.7.4 under `images/previews/` are not listed in any manifest; they are unused and can be removed from the storage by hand.

## 2. Environment configuration

### Local disk

Local storage is the default. No additional storage settings are required:

```ini
STORAGE_DEFAULT = local
```

Files are stored beneath `writable/uploads/`. Keep this directory outside the public web root and ensure the PHP process can create, read, and delete files there.

### S3-compatible disk

Set the following values in the production `.env` file:

```ini
STORAGE_DEFAULT = s3

S3_ACCESS_KEY = your-access-key
S3_SECRET_KEY = your-secret-key
S3_REGION = us-east-1
S3_BUCKET = emun-files
S3_ENDPOINT =
S3_USE_PATH_STYLE_ENDPOINT = false
S3_PREFIX = emun
```

Replace example values with those supplied by the storage provider. Do not commit credentials or share them in logs, issue reports, or support messages.

| Setting | Required | Description |
|---|---|---|
| `STORAGE_DEFAULT` | Yes | Default disk for new uploads: `local` or `s3`. Defaults to `local`. |
| `S3_ACCESS_KEY` | Conditional | Access key. Configure together with the secret key, or leave both empty to use the AWS SDK default credential provider chain. |
| `S3_SECRET_KEY` | Conditional | Secret key. Configure together with the access key, or leave both empty to use the AWS SDK default credential provider chain. |
| `S3_REGION` | For S3 | Bucket region; defaults to `us-east-1`. |
| `S3_BUCKET` | For S3 | Bucket name. |
| `S3_ENDPOINT` | Optional | Custom endpoint URL for an S3-compatible provider. Must use HTTP or HTTPS. Leave empty for the standard AWS endpoint resolution. |
| `S3_USE_PATH_STYLE_ENDPOINT` | Optional | Boolean setting for providers that require path-style addressing. Defaults to `false`. |
| `S3_PREFIX` | Optional | Relative object-key prefix within the bucket. Defaults to an empty prefix. |
| `S3_PUBLIC_URL` | Optional | Base URL that serves the public thumbnail folder (bucket website, CDN). Leave empty to serve thumbnails through the application. |
| `S3_PUBLIC_PREFIX` | Optional | Extra folder for public thumbnails. Empty by default: public thumbnails live at `<S3_PREFIX>/thumbnails/...`. |
| `S3_USE_ACL` | Optional | `true` gives each public thumbnail the `public-read` ACL, for providers that publish single objects that way and have no bucket policy. Default `false`: no ACL is ever sent. Only public thumbnails get an ACL; originals and protected thumbnails never do. |
| `S3_PROTECTED_PREFIX` | Optional | Folder for authenticated and private thumbnails. Defaults to `protected`, so they never sit inside the public folder. |

If explicit credentials are used, both access key and secret key must be present. If both are empty, the AWS SDK credential provider chain is used. A partially configured credential pair is rejected.

### Public and protected thumbnails on S3

No ACL is ever sent. Visibility is the key area:

| Object | Key |
|---|---|
| Public thumbnail | `<S3_PREFIX>/thumbnails/YYYY/MM/<name>` |
| Authenticated or private thumbnail | `<S3_PREFIX>/protected/thumbnails/YYYY/MM/<name>` |
| Originals, attachments and everything else | `<S3_PREFIX>/<category>/YYYY/MM/<name>` |

To publish thumbnails, either set `S3_USE_ACL=true` (per-object `public-read`, if your provider supports ACLs) or allow anonymous `s3:GetObject` on `<S3_PREFIX>/thumbnails/*` only (bucket policy or CDN origin rule). With `S3_USE_ACL`, run `php spark emun:media-realign --execute` once after enabling it, so objects written earlier get the ACL. Nothing else must be public. Setting the policy on a wider prefix would expose files that must stay private.

If you upgraded from a development build that used `<S3_PREFIX>/public/thumbnails/...`, run `php spark emun:media-realign` (dry run), then `--execute`, **before** opening the bucket policy. It copies each object to the right key, verifies it, and removes the old one.

The S3 disk uses the bucket and prefix configured by the application. The application does not create a public object ACL for repository files; file access remains controlled by Emun's application routes and public thumbnail delivery process.

## 3. Upload validation and stored paths

The uploader validates the actual uploaded content MIME type against the application's allowlist. The maximum file size is **100 MiB per file**. The dashboard batch upload interface accepts up to **20 files per batch**.

Files are placed in a relative path based on MIME category and year/month:

```text
{category}/YYYY/MM/{random-name}.{extension}
```

Current categories include:

| MIME category | Path category |
|---|---|
| Raster images | `images/` |
| PDF | `pdf/` |
| ZIP | `archives/` |
| Text, CSV, RTF, Office, and OpenDocument files | `documents/` |
| Audio and video formats in the allowlist | `other/` |

The stored filename is generated by Emun and does not use the client-supplied filename. The original filename is retained separately in `item_files.original_name`.

Do not change a file's relative path or storage disk manually. The database record is the reference used by the application to locate the object.

## 4. `item_files` schema and file kinds

The `item_files` table records the storage and descriptive information for each file:

| Column | Purpose |
|---|---|
| `item_id` | Parent Item |
| `kind` | File role |
| `original_name` | Sanitized client filename |
| `stored_name` | Random generated storage filename |
| `is_primary` | Marks the primary original file where applicable |
| `access` | Public access policy for `original` and `attachment` files |
| `disk` | Storage disk name, such as `local` or `s3` |
| `path` | Relative path on that disk |
| `mime_type` | Detected MIME type |
| `extension` | Extension selected from the detected MIME type |
| `file_size` | Stored object size in bytes |
| `checksum` | SHA-256 checksum |
| `metadata` | Nullable JSON metadata |
| `created_at` | Record creation time |

The valid `kind` values are:

| Kind | Meaning |
|---|---|
| `original` | Uploaded source file |
| `thumbnail` | Generated thumbnail or manually uploaded cover image |
| `attachment` | Additional file associated with an Item |

There is no separate `preview` kind. A manual cover is stored as `kind = thumbnail`, just like an automatically generated thumbnail. The source is distinguished through metadata.


### Per-file access policy

The `access` column applies only to `original` and `attachment` records:

| Value | Public endpoint behavior |
|---|---|
| `public` | Available when the parent Item is published and its Collection is readable by the visitor: `public`, or `internal` for a signed-in user. |
| `authenticated` | Requires the same Item and Collection conditions, plus an authenticated user session. |
| `private` | Requires an authenticated user with `files.access.private` and permission to view the parent Item (`items.view.all`, or `items.view.own` when the user owns it). |

Missing or unrecognized access values are treated as `private` (fail-closed).

The `thumbnail` kind uses the same three values, but with its own rules and independently of the parent Item; see [Thumbnail delivery and visibility](#6-thumbnail-delivery-and-visibility).

The public file endpoints enforce both the parent Item/Collection visibility and the file's access policy. Knowing a file ID or URL does not bypass these checks. Dashboard file management is a separate authorization path and requires the relevant `files.manage.all` or `files.manage.own` permission. In the dashboard, opening or editing a `private` file also requires `files.access.private`; deleting one requires `files.access.private` or ownership of the parent Item.


### Image metadata

The `metadata` column is nullable JSON. For supported image content, Emun extracts:

- `width` — image width in pixels.
- `height` — image height in pixels.
- `format` — detected image format, such as `jpeg`, `png`, or `webp`.

Thumbnail records (`kind = thumbnail`) keep their own metadata, described in section 5.

Non-image files do not currently receive equivalent format-specific metadata from the image metadata extractor; their `metadata` value may be `NULL`.

## 5. Thumbnail assets

A thumbnail is an *asset*: image variants stored under `thumbnails/YYYY/MM/<random>-<s|m|l>.<ext>` on the default disk, described by one or more `item_files` rows with `kind = thumbnail`. The path is random and never contains an item ID, a URL, or the name of the original. Originals are never modified and never become assets.

Row fields used by a thumbnail:

| Field | Meaning |
|---|---|
| `path` | Representative variant. Rows that share a path share the asset. |
| `access` | Visibility of the asset: `public`, `authenticated`, or `private`. Independent of the item's own status or visibility. |
| `metadata.source` | `manual` or `generated`. |
| `metadata.owner_id` | User who owns the asset (decides who may manage a `private` one). |
| `metadata.source_file_id` | The original it was generated from, for generated thumbnails. |
| `metadata.variants` | `small`, `medium`, `large`: `{path, width, height, size}`. |

An item has one thumbnail. It comes from:

- **Automatic generation.** Uploading a *primary* JPEG, PNG, or WebP original generates it (a non-primary original does not). The asset inherits the access of its source file. When the source file later becomes stricter (`public` → `authenticated` → `private`), a more open generated asset follows it, also on other items that reuse the asset and even if one of them is locked; if that fails, the source file is not changed either. Opening the source file again never opens the thumbnail, and manual thumbnails never follow a file. A user may still publish the thumbnail on purpose in the Media Gallery. A manual thumbnail is never replaced by a generated one.
- **Manual upload.** "Upload Thumbnail" on the item form, or Kind `Thumbnail` in the item's Files upload form (for items whose files are not images: PDF, documents, archives). JPEG, PNG, or WebP only. It replaces the item's current thumbnail.
- **Media Gallery.** "Choose from Media Gallery" reuses an existing asset without copying it. The Gallery cannot upload.

The variants (sizes, quality, format) follow the image processing settings, which need PHP GD or Imagick. A failed generation never invalidates the original upload.

Removing a thumbnail from an item only removes that row. The files are deleted only when no other row, including rows of soft-deleted items, uses the same path. Deleting an asset in the Media Gallery shows its usage count first and never deletes an original.

## 6. Thumbnail delivery and visibility

Thumbnails are written to the *public area* of the disk when `access = public`, and to the protected area otherwise:

| Disk | Public thumbnails | Other thumbnails |
|---|---|---|
| Local | `public/uploads/thumbnails/…` (served by the web server) | `writable/uploads/thumbnails/…` |
| S3 | `<S3_PREFIX>/<S3_PUBLIC_PREFIX>/thumbnails/…` (see the S3 section) | `<S3_PREFIX>/<S3_PROTECTED_PREFIX>/thumbnails/…` |

Pages use direct URLs only for `public` rows, built from the row without touching storage. `authenticated` and `private` thumbnails are served by the application endpoint `media/{id}/{variant}`, which checks permission and returns 404 for what the user may not see. A public item never publishes a private thumbnail: if its thumbnail is not public, the item has no thumbnail on public pages.

Changing the access of an asset moves its objects between the areas. A copy already cached by a CDN or browser can stay reachable until its cache expires; purge the CDN when you make a public thumbnail private.

There is no fallback: when a thumbnail object is missing the page shows no thumbnail, and the application logs it. `public/uploads/thumbnails/` now holds the thumbnail objects themselves (not generated copies); the old `php spark thumbnails:sync` command no longer exists.

## 7. Backup and restore considerations

A complete backup must include:

1. The database, including all `item_files` records.
2. Every configured storage backend containing objects referenced by those records:
   - `writable/uploads/` for local-disk objects.
   - The relevant S3 bucket and prefix for S3-disk objects.
3. The production `.env` file, stored securely because it contains credentials and other secrets.
4. `public/uploads/site/`, which holds the site logo, favicon, and Open Graph image (see section 8).

`public/uploads/thumbnails/` holds the public thumbnail objects of the local disk and is part of the backup, like `writable/uploads/`.

When restoring, preserve the relative paths/object keys and the disk names recorded in `item_files`. Restoring only the database or only one of several configured storage disks can leave file records pointing to unavailable objects.

See [Backup and Restore Procedure](backup-restore.md) for the coordinated backup and recovery steps.

## 8. Site assets

The logo, favicon, and Open Graph image configured in [Site Settings](site-settings.md) are not part of the storage abstraction:

- They are written directly to `public/uploads/site/`, regardless of `STORAGE_DEFAULT`.
- They are not recorded in `item_files` and are not served through a PHP route.
- Changing the default storage disk does not move them.
- They are master files and must be included in backups.

## Related documentation

- [Site Settings](site-settings.md)
- [Deployment and Production Configuration](deployment.md)
- [Architecture](architecture.md)
- [Backup and Restore Procedure](backup-restore.md)
- [Draft-first File Upload Development Contract](architecture/draft-first-upload.md)
