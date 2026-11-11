
<?= $this->extend('setup/layout') ?>

<?= $this->section('content') ?>

<h1>Welcome to Emun</h1>

<p>
    Welcome to the Emun installation wizard.
    This wizard will guide you through the installation
    process and help you configure your application.
</p>

<p>
    Before proceeding, make sure you have the following
    information available:
</p>

<ul>
    <li>Database name</li>
    <li>Database username and password</li>
    <li>Database hostname and port</li>
</ul>

<p>
    The installation process will configure your database,
    create the required tables, and set up your first
    Super Administrator account.
</p>

<p>
    <a href="<?= installer_url('setup/requirements') ?>" class="button">
        Start Installation &rarr;
    </a>
</p>

<?= $this->endSection() ?>