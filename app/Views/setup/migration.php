
<?= $this->extend('setup/layout') ?>

<?= $this->section('content') ?>

<h1>Database Migration</h1>

<p>
    Emun is preparing your database by creating the required
    tables and database structure.
</p>

<?php if (! empty($error)): ?>
    <div class="alert alert-error">
        <?= esc($error) ?>
    </div>

    <p>
        Migration did not complete successfully.
        You can retry the process after checking the error.
    </p>

    <p>
        <a href="<?= installer_url('setup/migration') ?>" class="button">
            Retry Migration &rarr;
        </a>
    </p>
<?php else: ?>
    <p>
        The database migration process is being executed.
    </p>
<?php endif ?>

<?= $this->endSection() ?>