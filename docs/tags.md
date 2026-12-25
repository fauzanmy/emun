# Tags

Emun provides a shared Tag catalogue to classify Items across Collections. Tags are reusable labels: one Item can have multiple Tags, and one Tag can be attached to multiple Items.

Tags are global to the repository. They are not owned by a user or scoped to a Collection.

## Where Tags appear

- **Dashboard → Tags** (`/dash/tags`) is the management area for authorized users.
- Item create and edit forms allow authorized contributors to assign existing Tags.
- Public Item detail pages display the associated Tags as links.
- A public Tag page (`/tags/{slug}`) lists Items associated with that Tag.
- Public search matches Tag names in addition to the existing supported search fields.

## Permissions

Tag management and Tag assignment are separate capabilities.

| Permission | Purpose |
| --- | --- |
| `tags.view` | View the dashboard Tag list. |
| `tags.create` | Create Tags. |
| `tags.edit` | Rename existing Tags. |
| `tags.delete` | Delete Tags. |
| `tags.assign` | Assign existing Tags to Items. |

The current group matrix in `app/Config/AuthGroups.php` is:

| Group | Manage Tags | Assign Tags to Items |
| --- | --- | --- |
| `superadmin` | Yes | Yes |
| `admin` | Yes | Yes |
| `editor` | Yes | Yes |
| `author` | No | Yes |
| `user` | No | No |

The dashboard menu is shown based on `tags.view`, and Tag management routes independently enforce their corresponding permission. Hiding a menu entry is not the security boundary.

Authors can select Tags that already exist, but cannot create, rename, or delete the shared Tag catalogue. A user without `tags.assign` cannot assign Tags through the Item form.

## Managing the Tag catalogue

Users with the relevant permissions can open **Dashboard → Tags**.

The management page supports:

- Listing Tags.
- Filtering the list by Tag name using the search field.
- Creating a Tag.
- Renaming a Tag.
- Deleting a Tag.

Tag names are trimmed, must not be empty, and are limited to 100 characters. Tag names are unique. Attempting to create a duplicate name or rename a Tag to a name already in use is rejected.

A slug is generated from the Tag name. Slugs are unique and limited to 120 characters. If the generated slug is already in use, Emun appends a numeric suffix. Renaming a Tag regenerates its slug, so its public URL changes accordingly.

## Assigning Tags to Items

On the Item create or edit form, users with `tags.assign` can select one or more existing Tags.

When the selected Tag set is saved, it replaces the Item's previous Tag associations:

- Selecting multiple Tags associates all selected Tags with the Item.
- Saving with no selected Tags clears the Item's Tag associations.
- Editing an Item without changing the selection keeps the existing associations.
- The same Tag can be assigned to many Items.

Tag association changes are saved with the Item operation so an unsuccessful Item save does not leave a partially updated association.

## Data model

The Tag feature uses two tables.

### `tags`

| Column | Type / constraint | Purpose |
| --- | --- | --- |
| `id` | Unsigned BIGINT, primary key, auto increment | Tag identifier. |
| `name` | VARCHAR(100), unique, not null | Display name. |
| `slug` | VARCHAR(120), unique, not null | Public URL identifier. |
| `created_at` | DATETIME, nullable | Creation timestamp. |

### `item_tags`

| Column / constraint | Purpose |
| --- | --- |
| `item_id` | References `items.id`. |
| `tag_id` | References `tags.id`. |
| Composite primary key (`item_id`, `tag_id`) | Prevents duplicate association rows for the same Item and Tag. |
| Index on `tag_id` | Supports lookups by Tag. |
| Foreign key on `item_id`, `ON DELETE CASCADE` | Removes associations when an Item is deleted. |
| Foreign key on `tag_id`, `ON DELETE CASCADE` | Removes associations when a Tag is deleted. |

Deleting a Tag removes its rows from `item_tags`; it does not delete the associated Items.

The schema is created by these migrations:

- `app/Database/Migrations/2026-05-22-084222_Tags.php`
- `app/Database/Migrations/2026-05-22-093023_ItemTags.php`

## Public Tag pages and visibility

Public Tag pages use the route:

```text
/tags/{slug}
```

For example, `/tags/sejarah`.

A Tag page only lists Items that:

- Are associated with the requested Tag.
- Have `items.status = published`.
- Belong to a Collection with `collections.visibility = public`, or `internal` when the visitor is signed in.

The Tag controller applies `ItemModel::scopeVisible()` to this query. That shared scope requires a published Item, excludes soft-deleted Items and Collections, and requires a Collection the visitor may read: `public` for guests, `public` or `internal` for signed-in users.

The public Item detail page links each displayed Tag to its Tag page. Tag names can also match a public search query. Search applies the same scope, so matching a Tag name does not make a draft Item or an Item in a private Collection publicly discoverable.

The Tag page displays 12 Items per page. Pagination uses the theme's Pager links. A Tag page returns not found when the Tag does not exist, has no publicly accessible Items, or the requested page contains no Items.

Unknown Tag slugs return a not-found response.

## Search behavior

The public search keyword can match a Tag's `name`. The Tag lookup is performed as a subquery against `item_tags`, so an Item is not duplicated in the result set when more than one of its Tags matches the keyword.

Collection filtering, sorting, pagination, and the existing public visibility scope remain in place.

## Implementation reference

| Concern | Implementation |
| --- | --- |
| Tag model | `app/Models/TagModel.php` |
| Item–Tag relation | `app/Models/ItemTagModel.php` |
| Tag operations | `app/Libraries/Tags/TagService.php` |
| Service factory | `service('tags')`, configured in `app/Config/Services.php` |
| Dashboard CRUD | `app/Controllers/Dashboard/TagsController.php` |
| Public Tag page | `app/Controllers/Emun/TagController.php` |
| Public search | `app/Controllers/Emun/SearchController.php` |
| Dashboard and public routes | `app/Config/Routes.php` |
| Permission registry and group matrix | `app/Config/AuthGroups.php` |
| Tag models tests | `tests/integration/Tags/TagModelsTest.php` |
| Tag service tests | `tests/integration/Tags/TagServiceTest.php` |

## Tests

Run the focused integration tests with:

```bash
vendor/bin/phpunit tests/integration/Tags/TagModelsTest.php
vendor/bin/phpunit tests/integration/Tags/TagServiceTest.php
```

These tests cover Tag model behavior, unique slug generation, Tag lookup and validation, many-to-many association synchronization, and cascade cleanup when a Tag is deleted.

## Sitemap

Public Tag pages are included in the sitemap index through `/sitemap-tags.xml`. Only Tags with at least one published Item in a public, non-deleted Collection are listed. The sitemap includes at most 5,000 Tag URLs and uses the latest associated Item `updated_at` value as `<lastmod>`. See [XML Sitemap](sitemap.md) for details.

## Related documentation

- [Architecture](architecture.md)
- [Authorization Architecture](architecture/authorization.md)
- [User Management and Account Activation](user-management.md)
- [XML Sitemap](sitemap.md)