<?php
/**
 * @var array<string, mixed> $item
 * @var array<int, array<string, mixed>> $collections
 */
?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>

    <p>
        <a href="<?= route_to('dashboard.items.index') ?>">
            ← Back to Items
        </a>
    </p>

    <h1>Edit Item</h1>

    <form
        action="<?= route_to('dashboard.items.update', $item['id']) ?>"
        method="post"
    >

        <?= csrf_field() ?>

        <input
            type="hidden"
            name="_method"
            value="PUT"
        >

        <p>
            <label>Collection</label><br>

            <select name="collection_id" required>

                <option value="">
                    Select Collection
                </option>

                <?php foreach ($collections as $collection): ?>

                    <option
                        value="<?= $collection['id'] ?>"
                        <?= (int) old('collection_id', $item['collection_id']) === (int) $collection['id']
                            ? 'selected'
                            : '' ?>
                    >
                        <?= esc($collection['name']) ?>
                    </option>

                <?php endforeach ?>

            </select>
        </p>

        <p>
            <label>Title</label><br>

            <input
                type="text"
                name="title"
                value="<?= old('title', $item['title']) ?>"
                required
            >
        </p>

        <p>
            <label>Creator</label><br>

            <input
                type="text"
                name="creator"
                value="<?= old('creator', $item['creator']) ?>"
            >
        </p>

        <p>
            <label>Item Type</label><br>

            <input
                type="text"
                name="item_type"
                value="<?= old('item_type', $item['item_type']) ?>"
                readonly
            >
        </p>

        <p>
            <label>Item Date</label><br>

            <input
                type="date"
                name="item_date"
                value="<?= old('item_date', $item['item_date']) ?>"
            >
        </p>

        <p>
            <label>Status</label><br>

            <select name="status">

                <option
                    value="draft"
                    <?= old('status', $item['status']) === 'draft'
                        ? 'selected'
                        : '' ?>
                >
                    Draft
                </option>

                <option
                    value="published"
                    <?= old('status', $item['status']) === 'published'
                        ? 'selected'
                        : '' ?>
                >
                    Published
                </option>

                <option
                    value="archived"
                    <?= old('status', $item['status']) === 'archived'
                        ? 'selected'
                        : '' ?>
                >
                    Archived
                </option>

            </select>
        </p>

        <button type="submit">
            Update
        </button>

    </form>

</section>

<?= $this->endSection() ?>