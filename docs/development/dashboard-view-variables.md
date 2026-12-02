# Dashboard View Variables

This document defines the standard variables available to Dashboard views.

The purpose of this document is to establish a consistent naming convention and predictable data structures across all Dashboard modules.

Dashboard views should rely on documented variables instead of undocumented controller behavior.

---

# Philosophy

Views should be predictable.

Bad:

```php
<?= $data['title'] ?>
```

without knowing its structure.

Good:

```php
<?= esc($pageTitle) ?>
```

with a documented variable contract.

All Dashboard variables should:

* Use descriptive names
* Follow consistent structures
* Remain stable across releases
* Be documented before use

---

# Naming Conventions

Use:

```php
$pageTitle
```

instead of:

```php
$title
```

Use:

```php
$activeTheme
```

instead of:

```php
$theme
```

Use:

```php
$collections
```

instead of:

```php
$data
```

Variable names should describe their purpose.

---

# Global Variables

These variables may be used by multiple Dashboard modules.

---

## $pageTitle

Type:

```php
string
```

Purpose:

Page heading and browser title.

Example:

```php
$pageTitle = 'Themes';
```

Usage:

```php
<h1><?= esc($pageTitle) ?></h1>
```

Recommended for all Dashboard pages.

---

## $pageDescription

Type:

```php
string|null
```

Purpose:

Optional page description.

Example:

```php
$pageDescription =
    'Manage frontend themes.';
```

Usage:

```php
<p>
    <?= esc($pageDescription) ?>
</p>
```

---

## $breadcrumbs

Type:

```php
array<int,array<string,string>>
```

Structure:

```php
[
    [
        'label' => 'Dashboard',
        'url' => '/dash',
    ],
]
```

Future use:

```text
Breadcrumb Navigation
```

---

# Theme Variables

Used by:

```text
dashboard/themes/*
```

---

## $activeTheme

Type:

```php
string
```

Example:

```php
'default'
```

Purpose:

Currently activated theme slug.

Usage:

```php
if (
    $activeTheme === $theme['slug']
)
```

---

## $themes

Type:

```php
array<int,array<string,mixed>>
```

Structure:

```php
[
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
]
```

Example:

```php
[
    [
        'slug' => 'academic',

        'name' => 'Academic Theme',

        'version' => '1.0.0',

        'author' => 'Academic Project',

        'description' => 'Modern theme.',

        'homepage' => 'https://example.com',

        'license' => 'MIT',

        'screenshot' => '/dash/themes/screenshot/academic',
    ]
]
```

---

## $theme

Type:

```php
array<string,mixed>
```

Used for:

```text
Single Theme View
Theme Details
Theme Edit
```

Structure:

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

---

# Collection Variables

Used by:

```text
dashboard/collections/*
```

---

## $collections

Type:

```php
array<int,array<string,mixed>>
```

Structure:

```php
[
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
]
```

---

## $collection

Type:

```php
array<string,mixed>
```

Structure:

```php
[
    'id' => int,

    'parent_id' => ?int,

    'title' => string,

    'slug' => string,

    'description' => ?string,

    'visibility' => string,
]
```

---

## $parents

Type:

```php
array<int,array<string,mixed>>
```

Purpose:

Collection selection list.

Used in:

```text
Create Collection
Edit Collection
```

---

# Item Variables

Used by `dashboard/items/*`.

## $items

Type: `list<array<string,mixed>>`

The rows come from `items` and may include joined/derived fields used by the list view. Core database fields include:

```php
[
    'id' => int,
    'ulid' => string,
    'collection_id' => int|null,
    'created_by' => int,
    'owner_id' => int,
    'is_locked' => bool|int|string,
    'title' => string,
    'description' => string|null,
    'slug' => string,
    'item_type' => string,
    'status' => string,
    'metadata_schema' => string|null,
    'metadata' => array|string|null,
    'metadata_version' => int,
    'created_at' => string|null,
    'updated_at' => string|null,
    'deleted_at' => string|null,
]
```

A draft Item may have `collection_id = null`. Do not assume every Item already belongs to a Collection.

## $item

Type: `array<string,mixed>`

A single Item row with the same core fields as `$items`. Create/edit/show views may also receive related variables such as files, cover data, counters, and lock state; see [Dashboard Controller Contracts](dashboard-controller-contracts.md).

## $collections

Type: `list<array<string,mixed>>`

Collection rows used by Item filters and the create/edit Collection selector.

## Item type and metadata schema variables

- `$itemTypes` — map of digital-object type keys to labels (`document`, `image`, `audio`, `video`, `dataset`).
- `$schemaLabels` — map of metadata schema keys to labels (`general`, `book`, `thesis`, `journal`, `report`, `archive`, `kitab`).
- `$metadataFields` — map of metadata schema keys to their allowed metadata field names.
- `$selectedSchema` — currently selected metadata schema key.

These concepts are distinct: `item_type` describes the digital object, while `metadata_schema` describes the catalogue record.

---

# File Variables

Used by `dashboard/files/*` and the batch upload views under `dashboard/items/*`.

## $files

Type: `list<array<string,mixed>>`

Each entry is a complete `item_files` row. Core fields:

```php
[
    'id' => int,
    'item_id' => int,
    'kind' => string,
    'original_name' => string,
    'stored_name' => string,
    'is_primary' => bool|int|string,
    'access' => 'public'|'authenticated'|'private',
    'disk' => string,
    'path' => string,
    'mime_type' => string|null,
    'extension' => string|null,
    'file_size' => int|null,
    'checksum' => string|null,
    'metadata' => array|string|null,
    'created_at' => string|null,
]
```

The `access` policy applies to `original` and `attachment` files. A `thumbnail` is decorative and does not use per-file access control.

## $file

Type: `array<string,mixed>`

One `item_files` row using the same field names as `$files`.

## Batch upload $results

Type: `list<array<string,mixed>>`

A successful entry contains `success`, `name`, and `item`. A failed entry contains `success`, `name`, and a safe `message`. The view must branch on `success` before reading `item` or `message`.

---

# Settings Variables

Used by:

```text
dashboard/settings/*
```

---

## $groups

Type:

```php
list<string>
```

Purpose:

Setting groups the current user may manage. Only these tabs and forms are rendered.

Possible values:

```text
general
registration
footer
social
homepage
seo
analytics
```

---

## $values

Type:

```php
array<string,mixed>
```

Purpose:

Current value of each setting key, for the allowed groups only.

Example:

```php
[
    'siteTitle' => 'Emun',

    'enableRegistration' => true,

    'recentItems' => 6,
]
```

Keys follow the `Site.*` setting names. See [Site Settings](../site-settings.md).

---

## $assets

Type:

```php
array<string,array{url:string,custom:bool}>
```

Keys:

```text
siteLogo
siteFavicon
ogImage
```

Structure:

```php
[
    'siteLogo' => [
        'url' => string,

        'custom' => bool,
    ],
]
```

`url` is the preview URL. `custom` is `true` when an uploaded file is in use and `false` when the theme default is shown.

---

## $title and $subtitle

The settings controller passes the page heading as `$title` and `$subtitle`, like the other Dashboard controllers. The Dashboard header partial reads `$title`.

---

# Flash Variables

Used globally.

---

## success

Type:

```php
string
```

Example:

```php
session('success')
```

Purpose:

Success messages.

---

## error

Type:

```php
string
```

Example:

```php
session('error')
```

Purpose:

Failure messages.

---

## errors

Type:

```php
array<string,string>
```

Purpose:

Validation errors.

Example:

```php
session('errors')
```

---

# Reserved Variables

The following names should be reserved for future Dashboard use:

```php
$pageTitle

$pageDescription

$breadcrumbs

$filters

$pagination

$statistics

$activity
```

Avoid using these names for unrelated purposes.

---

# Variable Design Rules

## Prefer Singular and Plural Naming

Collection:

```php
$collection
```

Collection List:

```php
$collections
```

Theme:

```php
$theme
```

Theme List:

```php
$themes
```

Maintain consistency.

---

## Avoid Generic Names

Bad:

```php
$data

$result

$row

$object
```

Good:

```php
$themes

$items

$collections

$settings
```

---

## Document New Variables

Whenever a new variable becomes part of a controller contract:

```php
return view(
    ...
);
```

the variable should be added to this document.

This keeps Dashboard development predictable.

---

# Variable Lifecycle

Dashboard variables flow through:

```text
Controller
        ↓
Contract
        ↓
View
        ↓
Rendered UI
```

Controllers own the data.

Views consume the data.

Views should never assume undocumented structures.

---

# Summary

This document serves as the internal variable registry for the Emun Dashboard.

Core principles:

```text
Descriptive Names
        ↓
Stable Structures
        ↓
Documented Contracts
        ↓
Predictable Views
```

If every Dashboard module follows these conventions, UI development becomes significantly easier, safer, and more maintainable as Emun continues to grow.
