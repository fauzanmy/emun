
<?= $this->extend('setup/layout') ?>

<?= $this->section('content') ?>

<h1>Installation Complete!</h1>

<p>
    Emun has been successfully installed and configured.
</p>

<p>
    Your database is ready, and your Super Administrator
    account has been created.
</p>

<p>
    You can now log in to your Emun dashboard and start
    managing your repository.
</p>

<p>
    <a href="<?= installer_url('login') ?>" class="button">
        Go to Login &rarr;
    </a>
</p>

<?= $this->endSection() ?>