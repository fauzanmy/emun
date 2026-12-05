<?php

/**
 * @file app/Views/dashboard/tags/index.php
 * 
 * @var array<int, array<string, mixed>> $tags
 * @var string $keyword
 */

?>

<?= $this->extend('dashboard/baseof') ?>
<?= $this->section('content') ?>

<section>

    <h1>Tags</h1>

    <p>
        <a href="<?= url_to('dashboard.tags.create') ?>">
            + Create Tag
        </a>
    </p>

    <?php if (session('success')): ?>
        <p><?= esc(session('success')) ?></p>
    <?php endif ?>

    <?php if (session('error')): ?>
        <p><?= esc(session('error')) ?></p>
    <?php endif ?>

    <form method="get" class="search-form">

        <input
            type="search"
            name="q"
            value="<?= esc($keyword) ?>"
            placeholder="Search tags..."
        >

        <button type="submit">
            Search
        </button>

        <?php if ($keyword !== ''): ?>
            <a href="<?= url_to('dashboard.tags.index') ?>">
                Reset
            </a>
        <?php endif ?>

    </form>

    <hr>

    <?php if ($tags === []): ?>

        <p>No tags found.</p>

    <?php else: ?>

        <table class="modern-table">

            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Slug</th>
                    <th>Action</th>
                </tr>
            </thead>

            <tbody>

                <?php foreach ($tags as $tag): ?>

                    <tr>

                        <td><?= esc($tag['id']) ?></td>

                        <td><?= esc($tag['name']) ?></td>

                        <td><?= esc($tag['slug']) ?></td>

                        <td class="action-cell">

                            <a href="<?= url_to(
                                'dashboard.tags.edit',
                                $tag['id']
                            ) ?>">
                                Edit
                            </a>

                            <form
                                action="<?= url_to(
                                    'dashboard.tags.delete',
                                    $tag['id']
                                ) ?>"
                                method="post"
                                style="display:inline"
                            >

                                <?= csrf_field() ?>

                                <button
                                    type="submit"
                                    onclick="return confirm('Delete this tag? Existing item associations will also be removed.')"
                                >
                                    Delete
                                </button>

                            </form>

                        </td>

                    </tr>

                <?php endforeach ?>

            </tbody>

        </table>

    <?php endif ?>

</section>

<?= $this->endSection() ?>
