<?php

/** 
 * app/Views/dashboard/collections/edit.php
 * 
 * @var array<string, mixed> $collection
 * @var array<int, array<string, mixed>> $collections
 * @var array<string, mixed> $collection
 * @var array<int, array<string, mixed>> $collections
 */
?>

<?= $this->extend('dashboard/baseof') ?>
<?= $this->section('content') ?>

<section>

<h1>Edit Collection</h1>

<p>
    <a href="<?= url_to('dashboard.collections.index') ?>">
        ← Back to Collections
    </a>
</p>

<?php if (session('errors')): ?>

    <div>

        <ul>

            <?php foreach (session('errors') as $error): ?>

                <li><?= esc($error) ?></li>

            <?php endforeach ?>

        </ul>

    </div>

<?php endif ?>

<form
    action="<?= url_to(
        'dashboard.collections.update',
        $collection['id']
    ) ?>"
    method="post"
>

    <?= csrf_field() ?>

    <p>

        <label for="name">
            Name
        </label>

        <br>

        <input
            id="name"
            type="text"
            name="name"
            value="<?= esc(old('name', null, false) ?? $collection['name']) ?>"
            required
        >

    </p>

    <p>

        <label for="parent_id">
            Parent Collection
        </label>

        <br>

        <select
            id="parent_id"
            name="parent_id"
        >

            <option value="">
                --
            </option>

            <?php foreach ($collections as $parent): ?>

                <?php if ((int) $parent['id'] === (int) $collection['id']) continue; ?>

                <option
                    value="<?= $parent['id'] ?>"
                    <?= (int) old(
                        'parent_id',
                        $collection['parent_id']
                    ) === (int) $parent['id']
                        ? 'selected'
                        : '' ?>
                >
                    <?= esc($parent['name']) ?>
                </option>

            <?php endforeach ?>

        </select>

    </p>

    <p>

        <label for="description">
            Description
        </label>

        <br>

        <textarea
            id="description"
            name="description"
            rows="5"
        ><?= esc(old('description', null, false) ?? $collection['description'] ?? '') ?></textarea>

    </p>

    <p>

        <label for="visibility">
            Visibility
        </label>

        <br>

        <select
            id="visibility"
            name="visibility"
        >

            <option
                value="private"
                <?= old(
                    'visibility',
                    $collection['visibility']
                ) === 'private'
                    ? 'selected'
                    : '' ?>
            >
                Private
            </option>

            <option
                value="internal"
                <?= old(
                    'visibility',
                    $collection['visibility']
                ) === 'internal'
                    ? 'selected'
                    : '' ?>
            >
                Internal
            </option>

            <option
                value="public"
                <?= old(
                    'visibility',
                    $collection['visibility']
                ) === 'public'
                    ? 'selected'
                    : '' ?>
            >
                Public
            </option>

        </select>

        <br>

        <small>Private: dashboard only. Internal: any signed-in user. Public: everyone.</small>

    </p>

    <p>

        <label for="sort_order">
            Sort Order
        </label>

        <br>

        <input
            id="sort_order"
            type="number"
            name="sort_order"
            value="<?= old(
                'sort_order',
                $collection['sort_order']
            ) ?>"
        >

    </p>

    <p>

        <button type="submit">
            Update Collection
        </button>

    </p>

</form>

</section>
<?= $this->endSection() ?>