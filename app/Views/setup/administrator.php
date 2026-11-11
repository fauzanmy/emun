
<?= $this->extend('setup/layout') ?>

<?= $this->section('content') ?>

<h1>Create Super Administrator</h1>

<p>
    Create the first administrator account for your Emun
    installation. This account will have full administrative
    access to the application.
</p>

<?php if (! empty($error)): ?>
    <div class="alert alert-error">
        <?= esc($error) ?>
    </div>
<?php endif ?>

<form action="<?= installer_url('setup/administrator') ?>" method="post">
    <?= csrf_field() ?>

    <div class="form-group">
        <label for="email">Email Address</label>
        <input
            type="email"
            id="email"
            name="email"
            value="<?= esc($old['email'] ?? '') ?>"
            autocomplete="email"
            required
        >
    </div>

    <div class="form-group">
        <label for="username">Username</label>
        <input
            type="text"
            id="username"
            name="username"
            value="<?= esc($old['username'] ?? '') ?>"
            autocomplete="username"
            required
        >
    </div>

    <div class="form-group">
        <label for="password">Password</label>
        <input
            type="password"
            id="password"
            name="password"
            autocomplete="new-password"
            required
        >
    </div>

    <div class="form-group">
        <label for="password_confirm">Confirm Password</label>
        <input
            type="password"
            id="password_confirm"
            name="password_confirm"
            autocomplete="new-password"
            required
        >
    </div>

    <div class="form-actions">
        <a href="<?= installer_url('setup/migration') ?>" class="button-secondary">
            &larr; Back
        </a>

        <button type="submit" class="button">
            Create Administrator &rarr;
        </button>
    </div>
</form>

<?= $this->endSection() ?>