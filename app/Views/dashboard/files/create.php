<?php

/**
 * app/Views/dashboard/files/create.php
 * 
 * @var array<string,mixed> $item
 */
?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>

<h1>Upload File</h1>

<p>
    Item:
    <strong><?= esc($item['title']) ?></strong>
</p>

<form
    action="<?= route_to(
        'dashboard.files.store',
        $item['id']
    ) ?>"
    method="post"
    enctype="multipart/form-data"
>

    <?= csrf_field() ?>

    <p>
        <label for="kind">
            Kind
        </label>

        <br>

        <select
            name="kind"
            id="kind"
        >
            <option value="original">
                Original
            </option>

            <option value="preview">
                Preview
            </option>

            <option value="thumbnail">
                Thumbnail
            </option>

            <option value="attachment">
                Attachment
            </option>
        </select>
    </p>

    <p>
        <label for="file">
            File
        </label>

        <br>

        <input
            type="file"
            name="file"
            id="file"
            required
        >
    </p>

    <p>

        <label>

            <input
                type="checkbox"
                name="is_primary"
                value="1"
            >

            Primary File

        </label>

    </p>

    <button type="submit">
        Upload
    </button>

</form>

<p>
    <a href="<?= route_to(
        'dashboard.files.index',
        $item['id']
    ) ?>">
        Cancel
    </a>
</p>

</section>
<?= $this->endSection() ?>