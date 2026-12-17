# Dashboard View Variables

This document defines the standard variables available to Emun Dashboard views.

The purpose is to establish consistent naming conventions and predictable data structures across Dashboard modules.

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
<?= esc($title) ?>
```

with a documented variable contract.

All Dashboard variables should:

- Use descriptive names.
- Follow consistent structures.
- Remain stable across releases where possible.
- Be documented when introduced or changed.
- Match the data actually passed by their controllers.

Not every variable described as a shared convention is automatically available in every view. A view should only use variables explicitly passed by its controller or provided by the framework.

---

# Naming Conventions

Use descriptive names.

Good:

```php
$pageTitle
$activeTheme
$collections
$metadataForms
```

Avoid generic names:

```php
$title
$data
$result
$row
```

Generic names may still be used when they are part of an existing controller contract, such as `$title` in the Settings and File modules. Do not rename established variables without updating the corresponding controller and view contracts.

---

# Shared and Layout Variables

## `$title`

Type:

```php
string
```

Used by several Dashboard controllers as the page heading.

The Dashboard header partial also reads `$title`.

This variable is explicitly passed by modules such as Settings and Files. It is not guaranteed to exist in every Dashboard view unless the controller supplies it.

## `$subtitle`

Type:

```php
string
```

Optional page description or supporting heading text.

The Settings controller passes `$subtitle` to its view.

## `$pageTitle`

Type:

```php
string
```

Reserved naming convention for future or newly developed Dashboard pages.

It is not a universal variable automatically injected into every Dashboard view.

## `$pageDescription`

Type:

```php
string|null
```

Reserved naming convention for an optional page description.

## `$breadcrumbs`

Type:

```php
array<int,array<string,string>>
```

Reserved structure for future breadcrumb navigation.

Example:

```php
[
    [
        'label' => 'Dashboard',
        'url' => '/dash',
    ],
    [
        'label' => 'Themes',
        'url' => '/dash/themes',
    ],
]
```

---

# Theme Variables

Used by:

```text
dashboard/themes/*
```

## `$activeTheme`

Type:

```php
string
```

Purpose:

The currently activated theme slug.

Example:

```php
$activeTheme = 'default';
```

## `$themes`

Type:

```php
array<int,array<string,mixed>>
```

Purpose:

List of discovered themes.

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
    ],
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
    ],
]
```

## `$theme`

Type:

```php
array<string,mixed>
```

Purpose:

One theme record, used by theme detail or management views.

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

## `$collections`

Type:

```php
array<int,array<string,mixed>>
```

Purpose:

List of collections.

Structure:

```php
[
    [
        'id' => int,
        'parent_id' => int|null,
        'name' => string,
        'slug' => string,
        'description' => string|null,
        'visibility' => string,
        'created_at' => string|null,
        'updated_at' => string|null,
    ],
]
```

Collection names use the `name` field.

Do not assume that the database field is named `title`.

## `$collection`

Type:

```php
array<string,mixed>
```

Purpose:

One collection record.

Common fields:

```php
[
    'id' => int,
    'parent_id' => int|null,
    'name' => string,
    'slug' => string,
    'description' => string|null,
    'visibility' => string,
]
```

## `$parents`

Type:

```php
array<int,array<string,mixed>>
```

Purpose:

Available parent collections for collection creation and editing.

---

# Item Variables

Used by:

```text
dashboard/items/*
```

The Item module uses `item_type` and `metadata_schema` as separate concepts:

- `item_type` identifies the digital object type.
- `metadata_schema` identifies the metadata definition used by the Item.

Do not treat these values as interchangeable.

## `$items`

Type:

```php
array<int,array<string,mixed>>
```

Purpose:

Current Item list, including the filtered and paginated result set.

Core fields may include:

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

A Draft Item may have `collection_id = null`. Views must not assume that every Item already belongs to a Collection.

The exact fields available in a list row depend on the query and any joined or derived data.

## `$item`

Type:

```php
array<string,mixed>
```

Purpose:

One Item record.

The core structure follows the Item fields described under `$items`.

Create, edit, and show views receive additional variables depending on their workflow.

## `$collections`

Type:

```php
array<int,array<string,mixed>>
```

Purpose:

Collection options used by Item filters and create/edit forms.

The collection selector uses the collection `id` and `name` fields.

## `$itemTypes`

Type:

```php
array<string,string>
```

Purpose:

Available digital-object types and their display labels.

Source:

```php
Config\ItemTypes::$types
```

Example keys may include:

```text
document
image
audio
video
dataset
```

This list describes Item Type values. It is not a list of metadata schema keys.

## `$schemas`

Type:

```php
array<string,array<string,mixed>>
```

Purpose:

Metadata schemas available to the current Item form.

The array key is the schema key derived from the schema filename.

Schema definitions are discovered by `MetadataSchemaManager` from:

```text
app/Schemas/
writable/schemas/
```

The create view receives active schemas.

The edit view may also receive the current schema when it is inactive, so an existing Item can retain its schema while being edited.

The built-in `general` schema is currently available. Custom schema keys depend on the JSON files installed in `writable/schemas/`.

Do not hardcode a fixed list of schema keys in Dashboard views.

## `$metadataForms`

Type:

```php
array<string,string>
```

Purpose:

Rendered metadata form HTML, indexed by metadata schema key.

Each value is generated by `MetadataFormRenderer` using the corresponding schema fields.

Example structure:

```php
[
    'general' => '<!-- rendered metadata form -->',
    'thesis' => '<!-- rendered metadata form -->',
]
```

The actual keys depend on the schemas discovered by the Metadata Schema Manager.

Views display the rendered form for the selected schema. Only the selected schema form should be enabled for submission.

## `$selectedSchema`

Type:

```php
string
```

Purpose:

Metadata schema key currently selected by the create or edit form.

This value identifies a metadata schema. It does not identify the Item Type.

## `$schemaUnavailable`

Type:

```php
bool
```

Used by:

```text
dashboard/items/edit.php
```

Purpose:

Indicates that the Item's stored metadata schema is no longer available.

The edit workflow must not silently replace an unavailable schema with another schema. The user must explicitly select a valid active schema before changing to a different schema.

## `$owners`

Type:

```php
array<int,array<string,mixed>>
```

Purpose:

Available active user accounts for Item owner assignment.

The controller supplies owner accounts only when the current user has the `items.assign_owner` permission. Otherwise, the value is an empty array.

---

# Item Create View

View:

```text
dashboard/items/create.php
```

Controller:

```php
ItemController::create()
```

Variables passed:

| Variable | Type | Purpose |
|---|---|---|
| `$collections` | `array<int,array<string,mixed>>` | Collection selection |
| `$itemTypes` | `array<string,string>` | Available Item Types |
| `$schemas` | `array<string,array<string,mixed>>` | Active metadata schemas |
| `$metadataForms` | `array<string,string>` | Rendered forms indexed by schema key |
| `$selectedSchema` | `string` | Selected metadata schema key |
| `$owners` | `array<int,array<string,mixed>>` | Assignable active user accounts, or empty array |

The create form uses the following independent inputs:

```text
Collection
Title
Description
Owner (when permitted)
Item Type
Metadata Schema
Metadata fields
Cover (when supported by the form)
Status
```

The selected metadata schema determines which metadata form is displayed.

---

# Item Edit View

View:

```text
dashboard/items/edit.php
```

Controller:

```php
ItemController::edit()
```

Variables passed:

| Variable | Type | Purpose |
|---|---|---|
| `$item` | `array<string,mixed>` | Current Item |
| `$collections` | `array<int,array<string,mixed>>` | Collection selection |
| `$itemTypes` | `array<string,string>` | Available Item Types |
| `$schemas` | `array<string,array<string,mixed>>` | Active schemas plus the current schema when available |
| `$metadataForms` | `array<string,string>` | Rendered metadata forms |
| `$schemaUnavailable` | `bool` | Whether the stored schema is unavailable |
| `$selectedSchema` | `string` | Selected metadata schema key |
| `$thumbnail` | `array{id,name,url,source,access,usage_count}|null` | The item's thumbnail as the user may see it, or `null`. `url` is a direct URL for a public thumbnail, otherwise the protected `media/{id}/{variant}` endpoint. `usage_count` counts the rows that use the same asset. |
| `$canUseLibrary` | `bool` | Whether the user has `media.use` and may pick a thumbnail from the Media Gallery |
| `$canLock` | `bool` | Whether the current user may manage the Item lock |
| `$isLocked` | `bool` | Current Item lock state |
| `$owners` | `array<int,array<string,mixed>>` | Assignable active user accounts, or empty array |

The edit workflow supports:

- Updating Item information.
- Changing Item Type independently from metadata schema.
- Updating metadata using the selected schema.
- Preserving metadata keys omitted from the submitted form.
- Keeping an existing inactive schema when it has not been changed.
- Requiring an explicit active schema selection when the current schema is unavailable.
- Selecting or removing a manual cover.
- Selecting a thumbnail from the Media Gallery when permitted (`media.use`).
- Managing Item lock state when permitted.
- Assigning an owner when permitted.

The view must not silently replace an existing metadata schema.

---

# Item Index View

View:

```text
dashboard/items/index.php
```

Controller:

```php
ItemController::index()
```

Variables passed:

| Variable | Type | Purpose |
|---|---|---|
| `$items` | `array<int,array<string,mixed>>` | Current filtered Item list |
| `$pager` | `CodeIgniter\Pager\Pager` | Pagination |
| `$keyword` | `string` | Search keyword |
| `$collectionId` | `int` | Collection filter; `0` means no collection filter |
| `$status` | `string` | Status filter |
| `$sort` | `string` | Current sort option |
| `$view` | `string` | Current list view mode |
| `$isTrashView` | `bool` | Whether Trash is active |
| `$allCount` | `int` | Count of active Items |
| `$trashCount` | `int` | Count of soft-deleted Items |
| `$collections` | `array<int,array<string,mixed>>` | Collection filter options |

The Trash view uses the same Item list view with `$isTrashView` indicating the current mode.

## Item Show View

View:

```text
dashboard/items/show.php
```

Controller:

```php
ItemController::show(int $id)
```

Variables passed:

| Variable | Type | Purpose |
|---|---|---|
| `$item` | `array<string,mixed>` | Item record, including collection name when available |
| `$files` | `array<int,array<string,mixed>>` | Associated file records |
| `$counter` | `array<string,int>` | View, download, and like counters |
| `$thumbnail` | `array{id,name,url,source,access,usage_count}|null` | The item's thumbnail as the user may see it, or `null` |

The counter structure:

```php
[
    'view_count' => int,
    'download_count' => int,
    'like_count' => int,
]
```

---

# File Variables

Used by:

```text
dashboard/files/*
dashboard/items/upload.php
dashboard/items/upload-result.php
```

## `$files`

Type:

```php
array<int,array<string,mixed>>
```

Purpose:

List of `item_files` records associated with an Item.

Core structure:

```php
[
    [
        'id' => int,
        'item_id' => int,
        'kind' => string,
        'original_name' => string,
        'stored_name' => string,
        'is_primary' => bool|int|string,
        'access' => string,
        'disk' => string,
        'path' => string,
        'mime_type' => string|null,
        'extension' => string|null,
        'file_size' => int|null,
        'checksum' => string|null,
        'metadata' => array|string|null,
        'created_at' => string|null,
    ],
]
```

Valid file kinds:

```text
original
thumbnail
attachment
```

The `access` policy applies to `original` and `attachment` files.

A `thumbnail` is decorative and does not use per-file access control.

## `$file`

Type:

```php
array<string,mixed>
```

Purpose:

One complete `item_files` record.

It uses the same field structure as `$files`.

## Batch Upload `$results`

Type:

```php
array<int,array<string,mixed>>
```

Purpose:

Per-file results returned by the batch upload workflow.

Successful result:

```php
[
    'success' => true,
    'name' => string,
    'item' => array<string,mixed>,
]
```

Failed result:

```php
[
    'success' => false,
    'name' => string,
    'message' => string,
]
```

The view must check `success` before accessing `item` or `message`.

---

# File List View

View:

```text
dashboard/files/index.php
```

Controller:

```php
FileController::index(int $itemId)
```

Variables:

| Variable | Type | Purpose |
|---|---|---|
| `$title` | `string` | Page heading |
| `$item` | `array<string,mixed>` | Parent Item |
| `$files` | `array<int,array<string,mixed>>` | Associated files |

# Single File Upload View

View:

```text
dashboard/files/create.php
```

Controller:

```php
FileController::create(int $itemId)
```

Variables:

| Variable | Type | Purpose |
|---|---|---|
| `$title` | `string` | Page heading |
| `$item` | `array<string,mixed>` | Parent Item |

The form submits an uploaded file as `file`, with `kind` (`original`, `attachment`, or `thumbnail`), optional `is_primary`, and `access`. A `thumbnail` upload becomes the item's thumbnail asset (it must be a JPEG, PNG, or WebP image); a file already stored as an original or attachment can never be converted to a thumbnail.

Allowed access values:

```text
public
authenticated
private
```

Thumbnail uploads are always public.

# Batch Upload View

View:

```text
dashboard/items/upload.php
```

Controller:

```php
FileController::uploadBatch()
```

Variables:

| Variable | Type | Purpose |
|---|---|---|
| `$title` | `string` | Page heading |

# Batch Upload Results View

View:

```text
dashboard/items/upload-result.php
```

Controller:

```php
FileController::storeBatch()
```

Variables:

| Variable | Type | Purpose |
|---|---|---|
| `$title` | `string` | Page heading |
| `$results` | `array<int,array<string,mixed>>` | Per-file upload results |

Each result must be handled according to its `success` value.

# File Edit View

View:

```text
dashboard/files/edit.php
```

Controller:

```php
FileController::edit(int $id)
```

Variables:

| Variable | Type | Purpose |
|---|---|---|
| `$title` | `string` | Page heading |
| `$file` | `array<string,mixed>` | Complete file record |

---

# Settings Variables

Used by:

```text
dashboard/settings/*
```

## `$title`

Type:

```php
string
```

Purpose:

Settings page heading.

## `$subtitle`

Type:

```php
string
```

Purpose:

Supporting description for the Settings page.

## `$groups`

Type:

```php
array<int,string>
```

Purpose:

Setting groups the current user may manage.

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

Only permitted groups and their forms should be rendered.

## `$values`

Type:

```php
array<string,mixed>
```

Purpose:

Current value of each setting key for the allowed groups.

Example:

```php
[
    'siteTitle' => 'Emun',
    'enableRegistration' => true,
    'recentItems' => 6,
]
```

Keys follow the `Site.*` setting names.

See [Site Settings](../site-settings.md).

## `$assets`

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

`url` is the preview URL.

`custom` is `true` when an uploaded file is in use and `false` when the theme default is shown.

---

# Flash Variables

Flash messages are provided through the session and rendered by the shared Dashboard flash partial.

## `success`

Type:

```php
string
```

Purpose:

Success message.

Example:

```php
session('success');
```

## `error`

Type:

```php
string
```

Purpose:

General failure or access message.

Example:

```php
session('error');
```

## `errors`

Type:

```php
array<string,string>
```

Purpose:

Validation errors.

Example:

```php
session('errors');
```

A view should display validation messages without assuming that every field has an error.

---

# Reserved Variables

The following names are reserved as conventions for future Dashboard development:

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

These variables are not automatically injected into every Dashboard view.

---

# Variable Design Rules

## Prefer Singular and Plural Naming

One record:

```php
$collection
$theme
$item
$file
```

A list:

```php
$collections
$themes
$items
$files
```

Maintain consistency.

## Avoid Generic Names

Avoid introducing new variables with unclear names:

```php
$data
$result
$row
$object
```

Prefer descriptive names:

```php
$metadataForms
$activeTheme
$collections
$uploadResults
```

Existing controller contracts may continue to use established names such as `$title` and `$values`.

## Document New Variables

Whenever a controller adds or changes data passed to a view:

```php
return view(
    'dashboard/example',
    [
        'exampleData' => $exampleData,
    ]
);
```

the corresponding view contract must be updated.

Do not document a variable as available if the controller does not pass it.

---

# Variable Lifecycle

Dashboard variables flow through:

```text
Controller
        ↓
View Contract
        ↓
View
        ↓
Rendered UI
```

Controllers own data preparation.

Views consume the data.

Views should not query databases, perform business operations, or assume undocumented structures.

---

# Related Documentation

- [Dashboard Overview](dashboard-overview.md)
- [Dashboard Controller Contracts](dashboard-controller-contracts.md)
- [Metadata Schema System](../metadata-schemas.md)
- [Site Settings](../site-settings.md)

---

# Summary

This document serves as the variable reference for Emun Dashboard views.

Core principles:

```text
Descriptive Names
        ↓
Accurate Structures
        ↓
Documented Contracts
        ↓
Predictable Views
```

The contract must describe the data actually passed by controllers. When implementation changes, update this document together with the affected controller and view.