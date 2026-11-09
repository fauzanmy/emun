<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>
    <p>
        <a href="<?= url_to('dashboard.items.index') ?>">
            &larr; Back to Items
        </a>
    </p>

    <h1>Upload Files</h1>

    <p>
        Each successfully uploaded file will create one Draft Item.
    </p>

    <?php if (session()->getFlashdata('errors')) : ?>
        <?php foreach (session()->getFlashdata('errors') as $error) : ?>
            <p><?= esc($error) ?></p>
        <?php endforeach ?>
    <?php endif ?>

    <form
        action="<?= url_to('dashboard.items.upload.store') ?>"
        method="post"
        enctype="multipart/form-data"
    >
        <?= csrf_field() ?>

        <p>
            <label for="files">Select files</label>
            <br>

            <input
                type="file"
                name="files[]"
                id="files"
                multiple
                required
            >
        </p>

        <p>
            Maximum 20 files per batch.
            Maximum 100 MB per file.
        </p>

        <button type="submit">
            Upload Files
        </button>
    </form>
</section>

<?= $this->endSection() ?>