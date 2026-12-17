# Dashboard Controller Contracts

This document defines the data contracts between Dashboard controllers and Dashboard views.

A controller contract describes:

* Which variables are passed to a view
* Expected variable types
* Expected array structure
* Required variables
* Optional variables

The goal is to ensure that Dashboard views remain predictable and interchangeable.

---

# Philosophy

Views should never guess data structures.

Bad:

```php
$theme['author']
```

without knowing whether the field exists.

Good:

```php
$theme['author'] ?? null
```

combined with documented controller contracts.

Every Dashboard view should have a documented input structure.

---

# Contract Format

Each contract should describe:

```text
View File
Required Variables
Variable Types
Array Structure
Notes
```

Example:

```php
return view(
    'dashboard/themes/index',
    [
        'themes' => $themes,
        'activeTheme' => $activeTheme,
    ]
);
```

Contract:

```text
themes
array<int,array<string,mixed>>

activeTheme
string
```

---

# Dashboard Home

View:

```text
dashboard/index.php
```

Status:

```text
Reserved for future implementation.
```

Expected variables:

```php
$pageTitle
string
```

Future versions may include statistics and activity summaries.

---

# Theme Manager

View:

```text
dashboard/themes/index.php
```

Controller:

```php
ThemeController::index()
```

Required variables:

```php
$themes
array<int,array<string,mixed>>

$activeTheme
string
```

---

# Theme Structure

Each theme:

```php
[
    'slug' => string,
    'name' => string,
    'version' => string,

    'author' => ?string,
    'description' => ?string,
    'homepage' => ?string,
    'license' => ?string,

    'screenshot' => ?string,
]
```

Example:

```php
[
    'slug' => 'academic',

    'name' => 'Academic Theme',

    'version' => '1.0.0',

    'author' => 'Academic Project',

    'description' => 'Modern repository theme.',

    'homepage' => 'https://example.com',

    'license' => 'MIT',

    'screenshot' => '/dash/themes/screenshot/academic',
]
```

---

# Theme Install Form

View:

```text
dashboard/themes/install.php
```

Controller:

```php
ThemeController::install()
```

Expected form field:

```php
theme_zip
```

Type:

```text
UploadedFile
```

Expected validation:

```text
uploaded
ext_in[zip]
max_size
```

---

# Theme Screenshot Endpoint

Controller:

```php
ThemeController::screenshot()
```

Input:

```php
$slug
string
```

Output:

```text
Image Response
```

Supported formats:

```text
png
jpg
jpeg
webp
```

---

# Collection Module

Status:

```text
Contract draft
```

View:

```text
dashboard/collections/index.php
```

Expected variables:

```php
$collections
array<int,array<string,mixed>>
```

Collection structure:

```php
[
    'id' => int,
    'parent_id' => ?int,

    'title' => string,
    'slug' => string,

    'description' => ?string,

    'visibility' => string,

    'created_at' => string,
    'updated_at' => string,
]
```

---

# Collection Create

View:

```text
dashboard/collections/create.php
```

Expected variables:

```php
$parents
array<int,array<string,mixed>>
```

Purpose:

```text
Parent collection selection.
```

---

# Collection Edit

View:

```text
dashboard/collections/edit.php
```

Expected variables:

```php
$collection
array<string,mixed>

$parents
array<int,array<string,mixed>>
```

---

# Item Module

## Item List

View:

```text
dashboard/items/index.php
```

Controller:

```php
ItemController::index()
```

Variables passed:

| Variable | Type | Description |
|---|---|---|
| `$items` | `array<int,array<string,mixed>>` | Current filtered and paginated Item rows. |
| `$pager` | CodeIgniter Pager | Pagination links and state. |
| `$keyword` | `string` | Search keyword. |
| `$collectionId` | `int` | Selected collection filter; `0` means no collection filter. |
| `$status` | `string` | Selected status filter. |
| `$sort` | `string` | Current sorting option. |
| `$view` | `string` | Current list view mode. |
| `$isTrashView` | `bool` | Whether the trash view is active. |
| `$allCount` | `int` | Count of active items within the current user's access scope. |
| `$trashCount` | `int` | Count of trashed items within the current user's access scope. |
| `$collections` | `array<int,array<string,mixed>>` | Collection options for filtering. |

The item list supports keyword search, collection filtering, status filtering, sorting, pagination, and trash view.

## Item Create

View:

```text
dashboard/items/create.php
```

Controller:

```php
ItemController::create()
```

Variables passed:

| Variable | Type | Description |
|---|---|---|
| `$collections` | `array<int,array<string,mixed>>` | Available Collection rows. |
| `$itemTypes` | `array<string,string>` | Item Type labels from `Config\ItemTypes::$types`. |
| `$schemas` | `array<string,array<string,mixed>>` | Active metadata schemas available for new items. |
| `$metadataForms` | `array<string,string>` | Rendered metadata form HTML, indexed by schema key. |
| `$selectedSchema` | `string` | Currently selected metadata schema key. |
| `$owners` | `array<int,array{id:int,username:string}>` | Active user accounts available for owner assignment; empty when the current user lacks `items.assign_owner`. |

### Metadata Form Contract

`$schemas` and `$metadataForms` serve different purposes:

- `$schemas` contains schema definitions and information such as label, version, and active status.
- `$metadataForms` contains HTML generated by `MetadataFormRenderer`.
- `$selectedSchema` determines which metadata form is displayed.
- Only the selected schema's form is enabled for submission.

`Item Type` and `Metadata Schema` are independent selections:

- `item_type` identifies the repository object's type.
- `metadata_schema` identifies the metadata structure used by the item.

They must not be treated as interchangeable values.

## Item Store

Controller:

```php
ItemController::store()
```

Input fields include:

```text
collection_id
title
description
owner_id             (when owner assignment is permitted)
cover                (optional UploadedFile)
item_type
metadata_schema
metadata
status
```

The controller validates the selected active metadata schema and prepares submitted metadata through `MetadataService`.

The resulting item stores:

```text
item_type
metadata_schema
metadata_version
metadata
```

Metadata validation can enforce required fields when the item is being published. Draft items do not require all schema fields to be populated.

## Item Edit

View:

```text
dashboard/items/edit.php
```

Controller:

```php
ItemController::edit(int $id)
```

Variables passed:

| Variable | Type | Description |
|---|---|---|
| `$item` | `array<string,mixed>` | Current Item row. |
| `$collections` | `array<int,array<string,mixed>>` | Available Collection rows. |
| `$itemTypes` | `array<string,string>` | Item Type labels from `Config\ItemTypes::$types`. |
| `$schemas` | `array<string,array<string,mixed>>` | Active schemas plus the selected item's current schema when it is available but inactive. |
| `$metadataForms` | `array<string,string>` | Rendered metadata form HTML for the schemas supplied to the view. |
| `$schemaUnavailable` | `bool` | Whether the item's current metadata schema cannot be found. |
| `$selectedSchema` | `string` | Schema key currently selected for editing. |
| `$thumbnail` | `array\|null` | The item's thumbnail (`id`, `name`, `url`, `source`, `access`, `usage_count`), or `null` when it has none or the user may not see it. |
| `$canUseLibrary` | `bool` | Whether the current user has `media.use` and can pick a thumbnail from the Media Gallery. |
| `$canLock` | `bool` | Whether the current user can change the item's lock state. |
| `$isLocked` | `bool` | Current item lock state. |
| `$owners` | `array<int,array{id:int,username:string}>` | Active user accounts available for owner assignment; empty when the current user lacks `items.assign_owner`. |

### Metadata Schema on Edit

The edit form has additional schema handling to preserve existing item metadata:

- Active schemas are available for selection.
- The current schema remains available for editing when it is inactive but still exists.
- An unavailable schema is not silently replaced with another schema.
- When the current schema is unavailable, `$schemaUnavailable` is set to `true`.
- The view displays a warning and requires the user to select an active schema before saving.
- Only the selected schema's metadata form is enabled for submission.

## Item Update

Controller:

```php
ItemController::update(int $id)
```

The update process:

- Preserves the current schema when no replacement schema is submitted.
- Allows the current schema to remain in use when it is inactive.
- Requires a newly selected schema to be active.
- Prepares metadata using the selected schema and existing metadata.
- Preserves existing metadata keys that are not submitted.
- Updates `metadata_schema` and `metadata_version` with the selected schema information.

The update also handles thumbnail changes, Media Gallery selection, and thumbnail removal through the cover manager.

## Item Show

View:

```text
dashboard/items/show.php
```

Controller:

```php
ItemController::show(int $id)
```

Variables passed:

- `$item` — Item row, including collection name.
- `$files` — associated item file rows.
- `$counter` — item view, download, and like counters.
- `$thumbnail` — the item's thumbnail for display, or `null`.

---

# File Module

## File List

View:

```text
dashboard/files/index.php
```

Controller:

```php
FileController::index(int $itemId)
```

Variables: `title` (string), `item` (Item row), and `files` (list of complete `item_files` rows).

## Single File Upload

View:

```text
dashboard/files/create.php
```

Controller:

```php
FileController::create(int $itemId)
```

Variables: `title` (string) and `item` (Item row).

The form submits an `UploadedFile` as `file`, with `kind` (`original`, `attachment`, or `thumbnail`), optional `is_primary`, and `access`. The allowed access values are `public`, `authenticated`, and `private`. With `kind = thumbnail` the file is passed to `ThumbnailService::createFromUpload()` with the chosen access and replaces the item's current thumbnail; `FileController::updateFileKind()` never accepts `thumbnail`.

## Batch Upload

View:

```text
dashboard/items/upload.php
```

Controller:

```php
FileController::uploadBatch()
```

Variable: `title` (string).

## Batch Upload Results

View:

```text
dashboard/items/upload-result.php
```

Controller:

```php
FileController::storeBatch()
```

Variables: `title` (string) and `results` (list). Each successful result contains `success = true`, `name`, and the created `item`; each failed result contains `success = false`, `name`, and a user-safe `message`.

## File Edit

View:

```text
dashboard/files/edit.php
```

Controller:

```php
FileController::edit(int $id)
```

Variables: `title` (string) and `file` (complete `item_files` row).

# Settings Module

Status:

```text
Implemented (Site Settings)
```

View:

```text
dashboard/settings/index.php
```

Controller:

```php
SettingsController::index()
```

Required variables:

```php
$title
string

$subtitle
string

$groups
list<string>

$values
array<string,mixed>

$assets
array<string,array{url:string,custom:bool}>
```

Notes:

```text
groups
Setting groups the current user may manage:
general, registration, footer, social,
homepage, seo, analytics.

values
Current value per setting key, for the
allowed groups only.

assets
Keys: siteLogo, siteFavicon, ogImage.
url is the preview URL; custom is true when
an uploaded file is in use.
```

---

# Settings Save

Controller:

```php
SettingsController::save(string $group)
```

Route parameter:

```php
$group
string
```

Unknown groups return a 404. The permission of the group is checked in the controller:

```text
general, footer, social,
homepage, seo             settings.general
registration              settings.registration
analytics                 settings.analytics
```

Form fields:

```text
general
siteTitle, siteTagline, siteDesc, contactEmail
siteLogo (UploadedFile), siteFavicon (UploadedFile)

registration
enableRegistration (checkbox, "1")

footer
footerInfo, copyrightText

social
socialFacebook, socialInstagram, socialTwitter,
socialYoutube, socialLinkedin, socialThreads,
socialTiktok, socialWhatsApp, socialTelegram

homepage
showRecentItems, showCollections, showSearchForm
(checkboxes), recentItems

seo
allowIndexing (checkbox), ogImage (UploadedFile)

analytics
trackingCode
```

Optional field:

```php
reset_asset
```

Value: `siteLogo` or `siteFavicon` (group `general`), `ogImage` (group `seo`). Restores the asset to the theme default. It is handled before any other field.

Responses:

```text
Success       redirect to the settings page
              (#group fragment) with flash "success"

Failure       redirect with old input
              and flash "errors"

No permission redirect with flash "error"
```

See [Site Settings](../site-settings.md) for validation rules and asset processing.

---

# Flash Message Contract

All Dashboard modules should support:

Success:

```php
success
```

Error:

```php
error
```

Validation:

```php
errors
```

Example:

```php
return redirect()
    ->back()
    ->with(
        'success',
        'Theme activated.'
    );
```

---

# Controller Responsibilities

Controllers should:

* Validate input
* Call services
* Prepare view data
* Return views

Controllers should not:

* Render HTML
* Contain business logic
* Perform complex filesystem operations

Business logic belongs in services and libraries.

---

# View Responsibilities

Views should:

* Render HTML
* Display data
* Display validation errors

Views should not:

* Query databases
* Modify files
* Change application state

---

# Contract Evolution

Controller contracts are considered internal APIs.

Whenever a controller changes the structure of data passed to a view:

```php
return view(
    ...
);
```

the corresponding contract documentation should be updated.

This ensures that Dashboard UI development remains predictable.

---

# Future Modules

Future modules should define contracts before UI implementation.

Examples:

```text
Activity Dashboard
Metadata Schema Manager
Tag Manager
REST API Manager
Auto Update
```

Doing so prevents undocumented view dependencies.

---

# Summary

Dashboard Controller Contracts define the communication layer between controllers and views.

Architecture:

```text
Controller
        ↓
Contract
        ↓
View
```

If the contract remains stable, the Dashboard UI can evolve without requiring controller rewrites.

This principle is one of the foundations of maintainable Dashboard development in Emun.