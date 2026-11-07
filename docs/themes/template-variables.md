# Theme Template Variables

Emun uses CodeIgniter 4's native View system to render theme templates.

Each frontend template receives data from its corresponding controller. Themes use ordinary PHP variables and arrays to display that data.

This document describes the variables currently passed to each frontend template.

---

## Template Overview

Emun currently uses four frontend templates:

| Template | Controller | Purpose |
|---|---|---|
| `home.php` | `HomeController` | Repository homepage |
| `section.php` | `CollectionController` | Collection details and items |
| `page.php` | `ItemController` | Repository item details and files |
| `search.php` | `SearchController` | Search results |

The variables are passed to the templates through CodeIgniter's `view()` function.

---

## Common Variable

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

The variable is available to the layout and included partials as well as the main template.

---

## 1. Home Template

**File:** `home.php`

**Controller:** `HomeController`

### Available variables

| Variable | Type | Description |
|---|---|---|
| `$pageTitle` | `null` | Page title |
| `$collections` | `array` | List of public collections |
| `$recentItems` | `array` | Latest published items from public collections |

### `$collections`

An array of collection records.

Each record contains the collection fields, including:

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

`item_count` is calculated by the controller and is not a regular collection table column.

### Example

```php
<?php foreach ($collections as $collection) : ?>

    <article>
        <h2>
            <a href="<?= url_to(
                'emun.collections.show',
                $collection['slug']
            ) ?>">
                <?= esc($collection['name']) ?>
            </a>
        </h2>

        <p>
            <?= (int) $collection['item_count'] ?> items
        </p>

        <?php if (! empty($collection['description'])) : ?>
            <p><?= esc($collection['description']) ?></p>
        <?php endif ?>
    </article>

<?php endforeach ?>
```

The homepage only receives public collections. The item count includes published items.

### `$recentItems`

An array of recently added published items from public collections.

The number of items is controlled by the Site.recentItems setting in the dashboard. The default value is 6.

Items are ordered by items.created_at in descending order.

Each record contains:

| Field | Description |
|---|---|
| id | Item ID |
| ulid | Unique ULID identifier |
| slug | Item URL identifier |
| title | Item title |
| creator | Item creator |
| item_type | Item type |
| item_date | Original item date |
| created_at | Date the item was added |
| collection_name | Parent collection name |
| collection_slug | Parent collection slug |

Example:

```php
<?php foreach ($recentItems as $item) : ?>

    <article>
        <h2>
            <a href="<?= url_to(
                'emun.items.show',
                $item['slug'] ?: $item['ulid']
            ) ?>">
                <?= esc($item['title']) ?>
            </a>
        </h2>

        <p><?= esc($item['collection_name']) ?></p>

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

### `$items`

An array of published item records belonging to the current collection.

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

### Example

```php
<h1><?= esc($collection['name']) ?></h1>

<?php if (! empty($collection['description'])) : ?>
    <p><?= esc($collection['description']) ?></p>
<?php endif ?>

<ul>
    <?php foreach ($items as $item) : ?>
        <li>
            <a href="<?= url_to(
                'emun.items.show',
                $item['slug'] ?: $item['ulid']
            ) ?>">
                <?= esc($item['title']) ?>
            </a>

            <?php if (! empty($item['item_date'])) : ?>
                <span><?= esc($item['item_date']) ?></span>
            <?php endif ?>
        </li>
    <?php endforeach ?>
</ul>
```

The controller only provides public collections and their published items.

---

## 3. Item Template

**File:** `page.php`

**Controller:** `ItemController`

### Available variables

| Variable | Type | Description |
|---|---|---|
| `$pageTitle` | `string` | Item title |
| `$item` | `array` | Item record |
| `$collection` | `array` | Parent collection record |
| `$files` | `array` | Files associated with the item |
| `$counter` | `array|null` | Item statistics |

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

The `description` field contains an optional short description of the item.
It can be used to provide a concise summary on the public item page.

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

### `$files`

An array of files associated with the item.

Each file record contains:

| Field | Description |
|---|---|
| `id` | File ID |
| `item_id` | Associated item ID |
| `kind` | File kind |
| `original_name` | Original filename |
| `stored_name` | Stored filename |
| `is_primary` | Whether this is the primary file |
| `disk` | Storage disk |
| `path` | Storage path |
| `mime_type` | MIME type |
| `extension` | File extension |
| `file_size` | File size in bytes |
| `checksum` | File checksum |
| `created_at` | Creation date |

Use the named download route to generate download links. Do not construct storage URLs directly from the file's `path` or `stored_name`.

### `$counter`

Contains item statistics:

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

<p>
    Collection:
    <?= esc($collection['name']) ?>
</p>

<?php if (! empty($item['creator'])) : ?>
    <p>Creator: <?= esc($item['creator']) ?></p>
<?php endif ?>

<p>
    Views:
    <?= number_format((int) ($counter['view_count'] ?? 0)) ?>
</p>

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

The search keyword received from the `q` query parameter.

An empty string means no keyword was provided.

### `$collectionId`

The selected collection ID received from the `collection` query parameter.

A value of `0` means no collection filter was selected.

### `$sort`

The sorting option received from the `sort` query parameter.

Supported values:

| Value | Sorting |
|---|---|
| ` ` (empty) | Newest first |
| `oldest` | Oldest first |
| `title_asc` | Title A–Z |
| `title_desc` | Title Z–A |
| `views` | Most viewed |
| `downloads` | Most downloaded |

An unrecognized value currently falls back to newest-first ordering.

### `$collections`

An array of collection records used to populate the collection filter.

Each record contains the collection database fields.

### `$items`

An array containing the current page of search results.

The controller selects the following fields:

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

The collection fields are returned using aliases:

- `collections.name AS collection_name`
- `collections.slug AS collection_slug`

The counter fields are returned through a left join with `item_counters`.

Search results are limited to 12 items per page.

**Important:** Search result records do not contain every field from the `items` table. Only the fields selected by `SearchController` are available.

### `$pager`

A CodeIgniter Pager instance used to render pagination links.

Example:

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
                value="<?= $collection['id'] ?>"
                <?= (int) $collectionId === (int) $collection['id']
                    ? 'selected'
                    : '' ?>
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
            <a href="<?= url_to(
                'emun.items.show',
                $item['slug'] ?: $item['ulid']
            ) ?>">
                <?= esc($item['title']) ?>
            </a>
        </h2>

        <?php if (! empty($item['creator'])) : ?>
            <p><?= esc($item['creator']) ?></p>
        <?php endif ?>

        <?php if (! empty($item['collection_name'])) : ?>
            <p><?= esc($item['collection_name']) ?></p>
        <?php endif ?>

        <p>
            Views: <?= (int) ($item['view_count'] ?? 0) ?>
        </p>

        <p>
            Downloads: <?= (int) ($item['download_count'] ?? 0) ?>
        </p>
    </article>

<?php endforeach ?>

<?= $pager->links() ?>
```

---

## Working With Template Data

Theme templates use standard PHP arrays and CodeIgniter's native View features.

### Escape output

Always escape dynamic values before displaying them in HTML:

```php
<h1><?= esc($item['title']) ?></h1>
```

For numeric values, cast them to the expected type:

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

### Work with arrays

Use ordinary PHP loops:

```php
<?php foreach ($files as $file) : ?>
    <p><?= esc($file['original_name']) ?></p>
<?php endforeach ?>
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

- Controllers are responsible for retrieving and preparing data.
- Themes are responsible for presenting that data.
- Theme templates must not query the database directly.
- Do not assume a variable or field exists unless it is documented or provided by the controller.
- Do not assume every template receives the same data.
- Use CodeIgniter's native View features and ordinary PHP syntax.
- Use `esc()` for dynamic HTML output.

The data contract described here reflects the current Emun controller implementation. If a controller changes the data it passes to a template, this documentation should be updated accordingly.