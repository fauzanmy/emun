# View Guidelines

This document defines the standards for writing Dashboard and Frontend views in Emun.

The goal is to keep views:

* Readable
* Consistent
* Easy to maintain
* Easy to extend

Views should focus on presentation only.

---

# Philosophy

Views are responsible for rendering data.

Views are not responsible for:

* Business logic
* Database queries
* File manipulation
* Complex calculations

Architecture:

```text
Controller
        ↓
Prepared Data
        ↓
View
        ↓
HTML Output
```

A view should assume that all required data has already been prepared.

---

# Keep Logic Out of Views

Good:

```php
<?php foreach ($items as $item) : ?>

    <h2>
        <?= esc($item['title']) ?>
    </h2>

<?php endforeach; ?>
```

Bad:

```php
<?php

$model = model(ItemModel::class);

$items = $model->findAll();

?>
```

Views should never query data directly.

---

# Preferred PHP Syntax

Use alternative syntax.

Good:

```php
<?php if ($item) : ?>

<?php endif; ?>
```

Good:

```php
<?php foreach ($items as $item) : ?>

<?php endforeach; ?>
```

Avoid:

```php
<?php

if ($item) {

}
```

inside templates.

Alternative syntax is easier to read in mixed PHP/HTML files.

---

# Escaping Output

Always escape user content.

Good:

```php
<?= esc($item['title']) ?>
```

Bad:

```php
<?= $item['title'] ?>
```

Use escaping by default.

---

# HTML First

Views should prioritize HTML readability.

Good:

```php
<article>

    <h2>
        <?= esc($item['title']) ?>
    </h2>

</article>
```

Bad:

```php
<?php echo '<article><h2>' .
esc($item['title']) .
'</h2></article>'; ?>
```

HTML should remain readable.

---

# Loop Structure

Preferred style:

```php
<?php foreach ($items as $item) : ?>

    <article>

        <h2>
            <?= esc($item['title']) ?>
        </h2>

    </article>

<?php endforeach; ?>
```

Spacing is intentional.

It improves readability.

---

# Empty State Handling

Always handle empty data.

Good:

```php
<?php if ($items !== []) : ?>

    <?php foreach ($items as $item) : ?>

        ...

    <?php endforeach; ?>

<?php else : ?>

    <p>
        No items found.
    </p>

<?php endif; ?>
```

Do not assume collections always contain data.

---

# Nested Loops

Keep nesting shallow.

Good:

```php
<?php foreach ($collections as $collection) : ?>

    <h2>
        <?= esc($collection['title']) ?>
    </h2>

<?php endforeach; ?>
```

Avoid deeply nested structures.

Bad:

```php
foreach (...)
{
    foreach (...)
    {
        foreach (...)
        {
            ...
        }
    }
}
```

Move complex preparation to controllers or services.

---

# Conditional Rendering

Good:

```php
<?php if ($activeTheme === $theme['slug']) : ?>

    Active

<?php endif; ?>
```

Avoid long conditions.

Bad:

```php
<?php if (
    $theme['slug'] === $activeTheme
    && $theme['version']
    && ...
) : ?>
```

Complex logic belongs in controllers.

---

# Form Structure

Recommended:

```php
<form
    method="post"
    action="<?= route_to(
        'themes.activate',
        $theme['slug']
    ) ?>"
>

    <?= csrf_field() ?>

    <button type="submit">
        Activate
    </button>

</form>
```

Each attribute should be easy to read.

---

# Route Usage

Always use route names.

Good:

```php
route_to(
    'themes.index'
)
```

Bad:

```php
'/dash/themes'
```

Views should never contain hardcoded routes.

---

# Recommended Indentation

Use:

```text
4 spaces
```

inside HTML templates.

Example:

```php
<section>

    <h1>Themes</h1>

</section>
```

Consistency is more important than personal preference.

---

# Array Variables Available for Looping

The following arrays are commonly provided by Dashboard controllers.

---

# Themes

Variable:

```php
$themes
```

Example:

```php
<?php foreach ($themes as $theme) : ?>

    <h2>
        <?= esc($theme['name']) ?>
    </h2>

<?php endforeach; ?>
```

Structure:

```php
[
    'slug',
    'name',
    'version',
    'author',
    'description',
    'homepage',
    'license',
    'screenshot',
]
```

---

# Collections

Variable:

```php
$collections
```

Example:

```php
<?php foreach (
    $collections as $collection
) : ?>

    <h2>
        <?= esc(
            $collection['title']
        ) ?>
    </h2>

<?php endforeach; ?>
```

Structure:

```php
[
    'id',
    'parent_id',
    'title',
    'slug',
    'description',
    'visibility',
]
```

---

# Items

Variable:

```php
$items
```

Example:

```php
<?php foreach ($items as $item) : ?>

    <article>

        <h2>
            <?= esc($item['title']) ?>
        </h2>

    </article>

<?php endforeach; ?>
```

Structure:

```php
[
    'id',
    'ulid',
    'collection_id',
    'title',
     'description',
    'slug',
    'status',
    'metadata',
]
```

---

# Files

Variable:

```php
$files
```

Example:

```php
<?php foreach ($files as $file) : ?>

    <p>
        <?= esc(
            $file['filename']
        ) ?>
    </p>

<?php endforeach; ?>
```

Structure:

```php
[
    'id',
    'item_id',
    'filename',
    'mime_type',
    'size',
]
```

---

# Dashboard Homepage Example

Example:

```php
$latestItems
```

Structure:

```php
array<int,array<string,mixed>>
```

Usage:

```php
<section>

    <h2>
        Latest Items
    </h2>

    <?php foreach (
        $latestItems as $item
    ) : ?>

        <article>

            <h3>
                <?= esc(
                    $item['title']
                ) ?>
            </h3>

        </article>

    <?php endforeach; ?>

</section>
```

---

# Collection Page Example

Display items from a collection.

Variables:

```php
$collection
$items
```

Usage:

```php
<h1>
    <?= esc(
        $collection['title']
    ) ?>
</h1>

<?php foreach ($items as $item) : ?>

    <article>

        <h2>
            <?= esc(
                $item['title']
            ) ?>
        </h2>

    </article>

<?php endforeach; ?>
```

---

# Recommended View Pattern

Preferred flow:

```text
Header
        ↓
Empty Check
        ↓
Loop
        ↓
Actions
        ↓
Footer
```

This pattern keeps pages predictable.

---

# Development Checklist

Before committing a view:

* Uses esc()
* Uses route_to()
* Uses csrf_field()
* No SQL
* No model access
* No business logic
* Handles empty data
* Uses alternative syntax
* HTML remains readable

If all checks pass, the view follows Emun standards.

---

# Summary

Views should remain simple.

Core principles:

```text
Prepared Data
        ↓
Simple Loop
        ↓
Escaped Output
        ↓
Readable HTML
```

A good view should be understandable in a few minutes, even months after it was written.
