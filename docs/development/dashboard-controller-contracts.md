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

View: `dashboard/items/index.php`

Controller: `ItemController::index()`

Variables passed:

| Variable | Type | Description |
|---|---|---|
| `items` | list of Item rows | Current filtered/paginated result set |
| `pager` | CodeIgniter Pager | Pagination links |
| `keyword` | string | Search keyword |
| `collectionId` | string or null | Collection filter |
| `status` | string or null | Status filter |
| `sort` | string | Sort option |
| `view` | string | Current list view mode |
| `isTrashView` | bool | Whether the trash view is active |
| `allCount` | int | Count of active items |
| `trashCount` | int | Count of trashed items |
| `collections` | list of Collection rows | Collection filter options |

## Item Create

View: `dashboard/items/create.php`

Controller: `ItemController::create()`

Variables passed:

- `collections` — available Collection rows.
- `itemTypes` — `Config\\ItemTypes::$types`, the digital-object type labels.
- `schemaLabels` — `Config\\ItemTypes::$schemaLabels`, the descriptive schema labels.
- `metadataFields` — schema-to-field definitions from `Config\\ItemTypes::$schemas`.
- `selectedSchema` — selected metadata schema.
- `owners` — active user accounts when the current user has `items.assign_owner`; otherwise an empty list.

## Item Edit

View: `dashboard/items/edit.php`

Variables include all create-form configuration plus:

- `item` — current Item row.
- `manualCover` and `coverImage` — selected manual cover record and display URL/data used by the form.
- `canUseLibrary` — whether the current user may select a manual thumbnail from the media library.
- `coverUsageCount` — number of item references to the selected physical cover object.
- `canLock` and `isLocked` — lock-control permission and current lock state.

## Item Show

View: `dashboard/items/show.php`

Variables passed:

- `item` — Item row.
- `files` — associated file rows.
- `counter` — item view/download counters.
- `manualCover` and `coverImage` — manual cover and its display representation.

---

# File Module

## File List

View: `dashboard/files/index.php`

Controller: `FileController::index(int $itemId)`

Variables: `title` (string), `item` (Item row), and `files` (list of complete `item_files` rows).

## Single File Upload

View: `dashboard/files/create.php`

Controller: `FileController::create(int $itemId)`

Variables: `title` (string) and `item` (Item row).

The form submits an `UploadedFile` as `file`, with `kind`, optional `is_primary`, and `access` for original/attachment files. The allowed access values are `public`, `authenticated`, and `private`; thumbnail uploads are always public.

## Batch Upload

View: `dashboard/items/upload.php`

Controller: `FileController::uploadBatch()`

Variable: `title` (string).

## Batch Upload Results

View: `dashboard/items/upload-result.php`

Controller: `FileController::storeBatch()`

Variables: `title` (string) and `results` (list). Each successful result contains `success = true`, `name`, and the created `item`; each failed result contains `success = false`, `name`, and a user-safe `message`.

## File Edit

View: `dashboard/files/edit.php`

Controller: `FileController::edit(int $id)`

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
Metadata Profiles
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
