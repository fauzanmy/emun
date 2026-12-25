<?php
/**
 * app/Views/dashboard/tags/create.php
 */
?>

<?= $this->extend('dashboard/baseof') ?>
<?= $this->section('content') ?>

<section>

    <h1>Create Tag</h1>

    <p>
        <a href="<?= url_to('dashboard.tags.index') ?>">
            ← Back to Tags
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

    <?php if (session('error')): ?>
        <p><?= esc(session('error')) ?></p>
    <?php endif ?>

    <form
        action="<?= url_to('dashboard.tags.store') ?>"
        method="post"
    >

        <?= csrf_field() ?>

        <p>

            <label for="name">
                Tag Name
            </label>

            <br>

            <input
                id="name"
                type="text"
                name="name"
                value="<?= esc(old('name', '', false)) ?>"
                maxlength="100"
                required
                autofocus
            >

        </p>

        <p>
            <button type="submit">
                Create Tag
            </button>
        </p>

    </form>

</section>

<?= $this->endSection() ?>
