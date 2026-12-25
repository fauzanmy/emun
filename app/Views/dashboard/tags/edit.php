<?php
/**
 * @file app/Views/dashboard/tags/edit.php
 *
 * @var array<string, mixed> $tag
 */
?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>

    <p>
        <a href="<?= url_to('dashboard.tags.index') ?>">
            &larr; Back to Tags
        </a>
    </p>

    <h1>Edit Tag</h1>

    <?php if (session('success')): ?>
        <p><?= esc(session('success')) ?></p>
    <?php endif ?>

    <?php if (session('error')): ?>
        <p><?= esc(session('error')) ?></p>
    <?php endif ?>

    <form
        action="<?= url_to('dashboard.tags.update', $tag['id']) ?>"
        method="post">

        <?= csrf_field() ?>

        <p>
            <label for="name">Tag Name</label><br>

            <input
                type="text"
                id="name"
                name="name"
                value="<?= esc(old('name', $tag['name'], false)) ?>"
                maxlength="100"
                required
            >

            <?php if (session('errors.name')): ?>
                <br>
                <small>
                    <?= esc(session('errors.name')) ?>
                </small>
            <?php endif ?>
        </p>

        <button type="submit">
            Update Tag
        </button>

        <a href="<?= url_to('dashboard.tags.index') ?>">
            Cancel
        </a>

    </form>

</section>

<?= $this->endSection() ?>
