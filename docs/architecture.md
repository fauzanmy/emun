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

A published Item belongs to a Collection. Draft Items created by the draft-first upload workflow may temporarily have `collection_id = NULL` until the author completes the record.

An Item separates two independent concepts:

- `item_type` describes the digital object kind, such as `document`, `image`, `audio`, `video`, or `dataset`.
- `metadata_schema` identifies the metadata structure used to catalogue the Item.

These values serve different purposes. An Item's type does not determine its metadata schema. For example, a book record can describe a document file while using a metadata schema intended for book cataloguing.

The available Item Types are defined in `app/Config/ItemTypes.php`. Metadata schemas are managed separately through the Metadata Schema System.

---

## Metadata Schema System

Emun uses a JSON-based metadata schema system to define the metadata fields available when creating and editing Items.

The system separates schema definitions from repository records and does not require a database table for schema definitions.

### Schema locations

Schema definitions are loaded from two locations:

```text
app/Schemas/
    Built-in schemas

writable/schemas/
    Custom schemas
```

The custom schema directory can be changed through the `SCHEMAS_PATH` environment configuration.

Built-in schemas are read-only application resources. Custom schemas are stored in the writable directory so administrators can maintain additional schemas without modifying application source files.

When both locations contain the same schema key, the built-in schema takes precedence. Invalid schema files are skipped and logged rather than being loaded as active schemas.

### Schema selection and storage

The selected schema key is stored in the Item's `metadata_schema` column. The metadata values themselves are stored as JSON in the `metadata` column.

The existing `item_type` and `metadata_schema` columns remain separate:

```text
item_type
    Identifies the digital object kind.

metadata_schema
    Identifies the metadata structure.

metadata
    Stores the Item's metadata values as JSON.
```

Schema definitions describe the fields and validation rules used by the application. They are not stored as individual database records.

### Metadata behavior

Metadata updates use merge behavior rather than replacing the entire JSON object:

- Submitted known fields are normalized and validated.
- An omitted field retains its existing value.
- An explicitly empty submitted field removes that key.
- Unknown existing metadata keys are preserved.
- Required-field validation is applied when publishing, not when saving drafts or processing bulk uploads.

This allows draft records to remain incomplete while preserving metadata that may not be part of the currently active schema.

### Schema availability

An inactive schema can remain associated with existing Items. Those Items can still display their stored metadata, and the existing schema selection can be retained when editing.

If an Item references an unknown schema, the application can use the general schema as a display fallback while preserving the original `metadata_schema` value. Updating such an Item requires selecting a valid active schema explicitly.

The fallback is intended for display; it does not silently replace the schema key stored on the Item.

### Schema management

The schema system provides CLI commands for inspection and maintenance:

```bash
php spark emun:schema:list
php spark emun:schema:check [key]
php spark emun:schema:delete <key>
```

Custom schema deletion is restricted. A schema cannot be deleted while it is referenced by an Item, including soft-deleted Items.

For the JSON format, supported field types, validation limits, and operational details, see [Metadata Schemas](metadata-schemas.md).

---

## Tags

Tags provide reusable, global labels for classifying Items across Collections. A Tag is independent of a Collection and can be assigned to multiple Items; an Item can have multiple Tags.

The relationship is many-to-many and is stored in the `item_tags` pivot table. Tag records are stored in `tags`, with unique `name` and `slug` values. Deleting a Tag removes its pivot associations through the database foreign-key cascade; it does not delete the associated Items.

Dashboard users with tag-management permissions maintain the shared Tag catalogue. Authors with `tags.assign` can select existing Tags when creating or editing Items, but cannot create, rename, or delete Tags.

Public Tag pages list only published Items in Collections the visitor may read (public, or internal when signed in). Tag names are also included as a search source. See [Tags](tags.md) for schema, permissions, workflows, public visibility, and test references.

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

An Item may contain multiple files.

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

Draft-first upload also allows files to be uploaded before the author completes the Item record. Such draft Items may temporarily exist without a Collection.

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

Visitors access published content through public-facing pages.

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
/tags/{slug}
```

Public Tag page listing published Items in Collections the visitor may read that use the Tag.

```text
/items/{slug}
```

Repository Item page.

```text
/search
```

Search interface.

```text
/download/{id}
```

File download endpoint.

```text
/items/{slug}/files/{fileId}/{file-name}.pdf
```

Inline PDF of an Item, with the same access checks as `/download/{id}`. Used as `citation_pdf_url`.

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

# File Storage Architecture

Emun separates file operations from the physical storage backend through a storage abstraction.

The configured disks are:

- `local` — stores objects beneath `writable/uploads/`.
- `s3` — stores objects in an S3-compatible bucket, optionally beneath a configured prefix.

`STORAGE_DEFAULT` selects the disk used for new uploads. Each `item_files` record also stores its own `disk` and relative `path`, so existing files continue to be read from the disk recorded for that file. Changing the default disk does not move existing objects.

The storage layer is implemented by `StorageInterface`, with `LocalStorage` and `S3Storage` drivers resolved through `StorageManager`. Application file operations use this abstraction rather than assuming that every object is a local path.

### File records and kinds

The `item_files` table stores the file kind, original/stored names, disk, relative path, MIME type, extension, size, checksum, and optional JSON `metadata`.

Allowed kinds are:

- `original` — uploaded source file.
- `thumbnail` — a thumbnail asset (generated or manually uploaded); see [Storage](storage.md#5-thumbnail-assets).
- `attachment` — additional file associated with an Item.

For citation meta tags, only a single public `original` PDF (`mime_type` = `application/pdf`, `access` = `public`) becomes `citation_pdf_url`, which points to `/items/{slug}/files/{fileId}/{file-name}.pdf`. When an Item has several such files, the tag is skipped. An `attachment` is never used, even when it is a PDF. Upload the full-text PDF as `original`, and other files, including thesis chapters split into separate PDFs, as `attachment`. See [Metadata Schemas](metadata-schemas.md#8-citation-meta-tags).

Per-file access is stored in `item_files.access` for every kind (`public`, `authenticated`, `private`). For a thumbnail it is the visibility of the asset and is independent of the visibility of the item: a public item never publishes a private thumbnail.

For supported raster images, metadata may contain `width`, `height`, and `format`. Thumbnail records keep `source`, `owner_id`, `source_file_id`, and `variants` in `metadata`. Metadata is nullable and is not populated with image dimensions for non-image files.

### Thumbnail delivery

Thumbnail objects live on the default storage disk. Public thumbnails are linked directly (web server, S3 public URL, or CDN); `authenticated` and `private` thumbnails are served by `media/{id}/{variant}` after a permission check. Nothing is copied or synchronized; the old `thumbnails:sync` command was removed. See [Storage](storage.md#6-thumbnail-delivery-and-visibility).

### Likes

Visitors can like a public Item from its page (`POST items/{id}/like`), in the style of a WordPress post-like plugin. There is no unlike.

- Signed-in users: one like per user per Item, whatever their IP address (unique `item_id` + `user_id` in `item_likes`).
- Guests: one like per IP address per Item, checked among guest rows (`user_id` is NULL). A signed-in user and a guest on the same address are counted apart.
- Every like row records the full IP address, the user agent and the time, so a burst of likes can be traced and removed, and reports (likes per period, popular Items, a user's liked Items) can be built later without a schema change. If a user is deleted, their likes stay as address-only rows.
- `item_counters.like_count` is the running total shown on the page; it moves only when a new row is added. Visitors behind one address share one guest like, and a guest whose address changes (for example IPv4 and IPv6 on one connection) can like again: treat the count as a sign of appreciation, not an exact metric.

The item page itself is the same for every visitor, so it stays cacheable. On every load its script posts to `items/{id}/view` (once per browser per day) or `items/{id}/counts` and shows the current view and like counts, and whether this visitor has already liked the Item. Both are POST only, so no browser, proxy or host cache can return an old answer.

The endpoints accept only publicly visible Items, are throttled per IP address and start no session for guests. They are CSRF-exempt because cached pages carry no token; the like endpoint also requires an AJAX request (`X-Requested-With: XMLHttpRequest`). The logic lives in `App\Libraries\Items\ItemLikeService`.

Future counters:

```text
Bookmarks
Activity Metrics
```

Counters are stored separately from repository content to keep Item records lightweight.

---

# Authentication and Authorization

Emun uses CodeIgniter Shield for authentication and authorization. Dashboard routes require an authenticated session, and individual modules/actions are protected by named permissions.

The configured groups are:

- `superadmin` — complete site control
- `admin` — day-to-day administration
- `editor` — repository review and content management
- `author` — creates and manages own Items
- `user` — basic dashboard and profile access

Permissions are declared centrally in `app/Config/AuthGroups.php` and mapped to groups. Examples include `items.view.all`, `items.view.own`, `items.edit.own`, `users.create`, `users.manage_roles`, `users.activate`, and `themes.manage`.

Item and file operations also apply ownership-aware checks. A user's group alone does not grant access to every record; the relevant permission and Item ownership determine the allowed operation.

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

Emun follows several security principles.

## Separation of Public and Private Resources

Theme templates:

```text
app/Views/
```

are never publicly accessible.

Only public assets are exposed through public directories such as:

```text
public/themes/
public/uploads/thumbnails/
```

Private repository files are delivered through application-controlled file operations and access checks.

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

## Validation First

Repository operations follow a validation-first approach.

Examples:

* Theme validation
* Metadata schema validation
* Metadata value validation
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
Full Text Search
Auto Update
Activity Dashboard
```

The Metadata Schema System and Tag System are part of the current architecture and are documented in [Metadata Schemas](metadata-schemas.md) and [Tags](tags.md).

Future components will extend Emun while preserving the core repository model:

```text
Collection
    ↓
Item
    ↓
Files
```

The simplicity of this model is the foundation that allows Emun to remain lightweight while supporting future growth.