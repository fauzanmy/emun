# Theme Template Variables

Emun uses CodeIgniter 4's native View system to render theme templates.

Each frontend template receives data from its controller. Themes use ordinary PHP variables and arrays to display that data.

This document describes the variables passed to each frontend template.

---

## Template Overview

Emun uses four frontend templates:

| Template | Controller | Purpose |
|---|---|---|
| `home.php` | `HomeController` | Repository homepage |
| `section.php` | `CollectionController` | Collection details and items |
| `page.php` | `ItemController` | Repository item details and files |
| `search.php` | `SearchController` | Search results |

The variables are passed to the templates through CodeIgniter's `view()` function.

The layout (`layout.php`) and every partial included with `$this->include()` receive the same variables as the template that extends or includes them. A partial can therefore read `$pageTitle` or `$seo` directly. See [Template Partials](template-partials.md).

---

## Common Variables

### `$pageTitle`

**Type:** `string|null`

A page title supplied by the controller.

| Template | Value |
|---|---|
| `home.php` | `null` |
| `section.php` | Collection name |
| `page.php` | Item title |
| `search.php` | Search title, optionally including the keyword |

Example:

```php
<?php if ($pageTitle !== null) : ?>
    <h1><?= esc($pageTitle) ?></h1>
<?php endif ?>
```

### `$seo`

**Type:** `array` (optional)

Extra data for the search engine and social media tags printed by `site_head_tags()`. Currently only `page.php` receives `$seo`. For other templates it is not set, so layouts and partials should read it with a fallback:

```php
<?php $seo = is_array($seo ?? null) ? $seo : []; ?>
```

All keys are optional:

| Key | Values | Default |
|---|---|---|
| `title` | `string` | Site title |
| `image` | Absolute URL | Site Open Graph image |
| `type` | `website`, `article` | `website` |
| `card` | `summary`, `summary_large_image` | `summary_large_image` |

Unknown `type` and `card` values are replaced by the default.

---

## 1. Home Template

**File:** `home.php`

**Controller:** `HomeController`

### Available variables

| Variable | Type | Description |
|---|---|---|
| `$pageTitle` | `null` | Page title |
| `$collections` | `array` | Public collections. Empty when `$showCollections` is `false` |
| `$recentItems` | `array` | Latest published items from public collections. Empty when `$showRecentItems` is `false` |
| `$showCollections` | `bool` | Whether to render the collections section |
| `$showRecentItems` | `bool` | Whether to render the recent items section |
| `$showSearchForm` | `bool` | Whether to render the search form |

### Homepage section flags

An administrator can switch these sections on or off in **Dashboard → Settings → Homepage**. When a section is off, the controller does not run its query and passes an empty array.

```php
<?php if ($showSearchForm ?? true) : ?>
    <!-- Search form -->
<?php endif ?>

<?php if ($showCollections ?? true) : ?>
    <!-- Collections -->
<?php endif ?>

<?php if ($showRecentItems ?? true) : ?>
    <!-- Recent items -->
<?php endif ?>
```

Use `?? true` so the template keeps working if a variable is missing. A theme that ignores the flags does not break; it only shows its "nothing available" message for a disabled section.

### `$collections`

An array of collection records. The homepage receives only public collections, ordered by name.

Each record contains the collection fields:

| Field | Description |
|---|---|
| `id` | Collection ID |
| `parent_id` | Parent collection ID, if any |
| `created_by` | User ID of the creator |
| `name` | Collection name |
| `slug` | Collection URL identifier |
| `description` | Collection description |
| `visibility` | Collection visibility |
| `sort_order` | Display order |
| `created_at` | Creation date |
| `updated_at` | Last update date |
| `deleted_at` | Soft-delete timestamp, if applicable |
| `item_count` | Number of published items in the collection |

`item_count` is calculated by the controller and is not a regular collection column.

Example:

```php
<?php foreach ($collections as $collection) : ?>

    <article>
        <h2>
            <a href="<?= url_to('emun.collections.show', $collection['slug']) ?>">
                <?= esc($collection['name']) ?>
            </a>
        </h2>

        <p><?= (int) $collection['item_count'] ?> items</p>

        <?php if (! empty($collection['description'])) : ?>
            <p><?= esc($collection['description']) ?></p>
        <?php endif ?>
    </article>

<?php endforeach ?>
```

### `$recentItems`

An array of the latest published items from public collections, ordered by `created_at` (newest first).

The number of items is controlled by the `Site.recentItems` setting (1–50). The default comes from `Config\Site`.

Each record contains only the fields selected by the controller:

| Field | Description |
|---|---|
| `id` | Item ID |
| `ulid` | Unique ULID identifier |
| `slug` | Item URL identifier |
| `title` | Item title |
| `creator` | Item creator |
| `item_type` | Item type |
| `item_date` | Original item date |
| `created_at` | Date the item was added |
| `collection_name` | Parent collection name |
| `collection_slug` | Parent collection slug |
| `thumbnail` | Preferred thumbnail record, or `null`. See [Thumbnails](#thumbnails) |

Other item fields, such as `description`, `status`, and `metadata`, are not included.

Example:

```php
<?php foreach ($recentItems as $item) : ?>

    <article>
        <h2>
            <a href="<?= url_to('emun.items.show', $item['slug'] ?: $item['ulid']) ?>">
                <?= esc($item['title']) ?>
            </a>
        </h2>

        <p>
            <a href="<?= url_to('emun.collections.show', $item['collection_slug']) ?>">
                <?= esc($item['collection_name']) ?>
            </a>
        </p>

        <?php if (! empty($item['creator'])) : ?>
            <p><?= esc($item['creator']) ?></p>
        <?php endif ?>
    </article>

<?php endforeach ?>
```

---

## 2. Collection Template

**File:** `section.php`

**Controller:** `CollectionController`

### Available variables

| Variable | Type | Description |
|---|---|---|
| `$pageTitle` | `string` | Collection name |
| `$collection` | `array` | Collection record |
| `$items` | `array` | Published items in the collection |

### `$collection`

Contains the collection's database fields:

- `id`
- `parent_id`
- `created_by`
- `name`
- `slug`
- `description`
- `visibility`
- `sort_order`
- `created_at`
- `updated_at`
- `deleted_at`

The controller returns only collections with `visibility = public`. Any other collection returns a 404.

### `$items`

An array of the published items in the collection, ordered by `item_date` (newest first), then by title.

Each record contains the item fields:

| Field | Description |
|---|---|
| `id` | Item ID |
| `ulid` | Unique ULID identifier |
| `collection_id` | Parent collection ID |
| `uploaded_by` | User ID of the uploader |
| `title` | Item title |
| `description` | Short item description; nullable, up to 200 characters |
| `slug` | Item URL identifier |
| `item_type` | Item type |
| `item_date` | Item date |
| `status` | Publication status |
| `creator` | Item creator |
| `metadata_schema` | Metadata schema identifier |
| `metadata` | Item metadata |
| `metadata_version` | Metadata version |
| `created_at` | Creation date |
| `updated_at` | Last update date |
| `deleted_at` | Soft-delete timestamp, if applicable |
| `thumbnail` | Preferred thumbnail record, or `null`. See [Thumbnails](#thumbnails) |

`thumbnail` is added by the controller and is not an item column.

Example:

```php
<h1><?= esc($collection['name']) ?></h1>

<?php if (! empty($collection['description'])) : ?>
    <p><?= esc($collection['description']) ?></p>
<?php endif ?>

<ul>
    <?php foreach ($items as $item) : ?>
        <li>
            <a href="<?= url_to('emun.items.show', $item['slug'] ?: $item['ulid']) ?>">
                <?= esc($item['title']) ?>
            </a>

            <?php if (! empty($item['item_date'])) : ?>
                <span><?= esc($item['item_date']) ?></span>
            <?php endif ?>
        </li>
    <?php endforeach ?>
</ul>
```

This page does not set `$seo`, so the site Open Graph image is used.

---

## 3. Item Template

**File:** `page.php`

**Controller:** `ItemController`

### Available variables

| Variable | Type | Description |
|---|---|---|
| `$pageTitle` | `string` | Item title |
| `$seo` | `array` | Open Graph data for this item |
| `$item` | `array` | Item record |
| `$collection` | `array` | Parent collection record |
| `$thumbnail` | `array\|null` | Preferred thumbnail record, or `null`. See [Thumbnails](#thumbnails) |
| `$files` | `array` | Downloadable files of the item |
| `$counter` | `array\|null` | Item statistics |

The controller returns a 404 unless the item is `published` and belongs to a `public` collection. When the item is requested by ULID, the controller redirects to the slug URL.

### `$item`

Contains the item's database fields:

- `id`
- `ulid`
- `collection_id`
- `uploaded_by`
- `title`
- `description`
- `slug`
- `item_type`
- `item_date`
- `status`
- `creator`
- `metadata_schema`
- `metadata`
- `metadata_version`
- `created_at`
- `updated_at`
- `deleted_at`

The `description` field is an optional short description that can be used as a summary on the item page.

The `metadata` field stores the item's JSON metadata. Its structure depends on the metadata schema used by the item.

### `$collection`

Contains the parent collection's database fields:

- `id`
- `parent_id`
- `created_by`
- `name`
- `slug`
- `description`
- `visibility`
- `sort_order`
- `created_at`
- `updated_at`
- `deleted_at`

### `$seo`

For an item page, `$seo` contains:

| Key | Value |
|---|---|
| `image` | The item's public thumbnail when its file exists, otherwise the site Open Graph image |
| `card` | `summary` with a thumbnail, `summary_large_image` otherwise |
| `type` | `article` |

Private and unpublished items return a 404 before this data is built, so no Open Graph metadata is exposed for them.

### `$files`

An array of the files that visitors may download, ordered by file ID. It contains files of kind `original` and `attachment` only. Thumbnails are not included; they are in `$thumbnail`.

Each file record contains:

| Field | Description |
|---|---|
| `id` | File ID |
| `item_id` | Associated item ID |
| `kind` | File kind: `original` or `attachment` |
| `original_name` | Original filename |
| `stored_name` | Stored filename |
| `is_primary` | Whether this is the primary file |
| `disk` | Storage disk |
| `path` | Storage path |
| `mime_type` | MIME type |
| `extension` | File extension |
| `file_size` | File size in bytes |
| `checksum` | File checksum |
| `metadata` | Nullable JSON metadata |
| `created_at` | Creation date |

Use the named download route to generate download links. Do not construct storage URLs from `path` or `stored_name`.

### `$counter`

Contains item statistics, or `null` when no counter record exists:

| Field | Description |
|---|---|
| `item_id` | Associated item ID |
| `view_count` | Number of views |
| `download_count` | Number of downloads |
| `like_count` | Number of likes |
| `updated_at` | Last update date |

The controller increments the view count before passing the counter to the template.

### Example

```php
<h1><?= esc($item['title']) ?></h1>

<?php if (! empty($item['description'])) : ?>
    <p><?= esc($item['description']) ?></p>
<?php endif ?>

<p>Collection: <?= esc($collection['name']) ?></p>

<?php if (! empty($item['creator'])) : ?>
    <p>Creator: <?= esc($item['creator']) ?></p>
<?php endif ?>

<p>Views: <?= number_format((int) ($counter['view_count'] ?? 0)) ?></p>

<h2>Files</h2>

<?php foreach ($files as $file) : ?>
    <p>
        <a href="<?= url_to('emun.download', $file['id']) ?>">
            <?= esc($file['original_name']) ?>
        </a>
    </p>
<?php endforeach ?>
```

---

## 4. Search Template

**File:** `search.php`

**Controller:** `SearchController`

### Available variables

| Variable | Type | Description |
|---|---|---|
| `$pageTitle` | `string` | Search page title |
| `$keyword` | `string` | Search keyword |
| `$collectionId` | `int` | Selected collection ID |
| `$sort` | `string` | Selected sorting option |
| `$collections` | `array` | Collection records for the filter |
| `$items` | `array` | Paginated search results |
| `$pager` | `CodeIgniter\Pager\Pager` | Pagination instance |

### `$keyword`

The search keyword received from the `q` query parameter. An empty string means no keyword was provided.

### `$collectionId`

The selected collection ID received from the `collection` query parameter. A value of `0` means no collection filter was selected.

### `$sort`

The sorting option received from the `sort` query parameter.

| Value | Sorting |
|---|---|
| empty | Newest first |
| `oldest` | Oldest first |
| `title_asc` | Title A–Z |
| `title_desc` | Title Z–A |
| `views` | Most viewed |
| `downloads` | Most downloaded |

An unrecognized value falls back to newest-first ordering.

### `$collections`

An array of collection records used to populate the collection filter. Each record contains the collection database fields.

### `$items`

An array containing the current page of search results, limited to 12 items per page.

The controller selects only these fields:

| Field | Description |
|---|---|
| `id` | Item ID |
| `ulid` | Item ULID |
| `slug` | Item URL identifier |
| `title` | Item title |
| `creator` | Item creator |
| `metadata` | Item metadata |
| `created_at` | Item creation date |
| `collection_name` | Parent collection name |
| `collection_slug` | Parent collection slug |
| `view_count` | Number of views |
| `download_count` | Number of downloads |

`collection_name` and `collection_slug` are aliases of the collection's `name` and `slug`. The counters come from a left join with `item_counters`, so they can be `null`.

**Important:** Search result records do not contain every field of the `items` table. Only the fields selected by `SearchController` are available.

### `$pager`

A CodeIgniter Pager instance used to render pagination links:

```php
<?= $pager->links() ?>
```

### Example

```php
<form method="get" action="<?= url_to('emun.search') ?>">

    <input
        type="search"
        name="q"
        value="<?= esc($keyword) ?>"
        placeholder="Search repository..."
    >

    <select name="collection">
        <option value="">All Collections</option>

        <?php foreach ($collections as $collection) : ?>
            <option
                value="<?= (int) $collection['id'] ?>"
                <?= (int) $collectionId === (int) $collection['id'] ? 'selected' : '' ?>
            >
                <?= esc($collection['name']) ?>
            </option>
        <?php endforeach ?>
    </select>

    <button type="submit">Search</button>

</form>

<?php foreach ($items as $item) : ?>

    <article>
        <h2>
            <a href="<?= url_to('emun.items.show', $item['slug'] ?: $item['ulid']) ?>">
                <?= esc($item['title']) ?>
            </a>
        </h2>

        <?php if (! empty($item['creator'])) : ?>
            <p><?= esc($item['creator']) ?></p>
        <?php endif ?>

        <?php if (! empty($item['collection_name'])) : ?>
            <p><?= esc($item['collection_name']) ?></p>
        <?php endif ?>

        <p>Views: <?= (int) ($item['view_count'] ?? 0) ?></p>
        <p>Downloads: <?= (int) ($item['download_count'] ?? 0) ?></p>
    </article>

<?php endforeach ?>

<?= $pager->links() ?>
```

---

## Thumbnails

A thumbnail is a record of the `item_files` table with `kind = thumbnail`. The controllers pick the preferred one for each item: a manually uploaded cover first, then a generated thumbnail.

Where it appears:

| Template | Variable |
|---|---|
| `home.php` | `$item['thumbnail']` in each `$recentItems` record |
| `section.php` | `$item['thumbnail']` in each `$items` record |
| `page.php` | `$thumbnail` |

The value is the `item_files` record, or `null` when the item has no thumbnail. The most useful fields are:

| Field | Description |
|---|---|
| `id` | File ID |
| `item_id` | Associated item ID |
| `stored_name` | Stored filename, used to build the public URL |
| `mime_type` | MIME type |
| `metadata` | Nullable JSON metadata (`width`, `height`, `format`, `source`) |

### Public URL

Public thumbnail copies are served directly from `public/uploads/thumbnails/`. The default theme builds the URL like this:

```php
<?php if (! empty($item['thumbnail'])) : ?>
    <img
        src="<?= esc(base_url(
            'uploads/thumbnails/item-' . (int) $item['id'] . '-' . $item['thumbnail']['stored_name']
        )) ?>"
        alt="<?= esc($item['title']) ?>"
        loading="lazy"
    >
<?php endif ?>
```

Public copies exist only for published items in public collections. See [Storage](../storage.md). Do not build thumbnail URLs from the record's `path` or `disk`, because the master file may be private or on remote storage.

---

## Working With Template Data

Theme templates use standard PHP arrays and CodeIgniter's native View features.

### Escape output

Escape dynamic values before displaying them in HTML:

```php
<h1><?= esc($item['title']) ?></h1>
```

Cast numeric values to the expected type:

```php
<?= (int) $item['id'] ?>
```

### Check optional values

Some fields can be `null` or empty:

```php
<?php if (! empty($item['creator'])) : ?>
    <p><?= esc($item['creator']) ?></p>
<?php endif ?>
```

### Use named routes

Generate application URLs with `url_to()`:

```php
<a href="<?= url_to('emun.home') ?>">Home</a>
```

For item links, use the slug with a ULID fallback:

```php
url_to('emun.items.show', $item['slug'] ?: $item['ulid'])
```

---

## Important Notes

- Controllers retrieve and prepare data. Themes present it.
- Theme templates must not query the database directly.
- Do not assume a variable or field exists unless it is documented here or passed by the controller.
- Do not assume every template receives the same data. For example, only `home.php` receives the section flags and only `page.php` receives `$seo`.
- Use `esc()` for dynamic HTML output.
- Use `site_head_tags()` for SEO and Open Graph markup instead of writing it by hand. See [Theme Functions](theme-functions.md#site-settings-helpers).

The data contract described here reflects the current controllers. If a controller changes the data it passes to a template, update this document.

## Related Documentation

- [Creating Your First Theme](creating-theme.md)
- [Template Partials](template-partials.md)
- [Theme Functions](theme-functions.md)
- [Site Settings](../site-settings.md)