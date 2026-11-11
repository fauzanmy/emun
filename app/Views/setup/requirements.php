<?php

/**
 * app/Views/dashboard/items/create.php
 * 
 * @var array<int, array<string, mixed>> $requirements
 * 
 */

?>

<?= $this->extend('setup/layout') ?>

<?= $this->section('content') ?>

<h1>Server Requirements</h1>

<p>
    Emun will check whether your server meets the requirements
    needed to run the application.
</p>

<h2>Required</h2>

<ul class="requirements-list">
    <?php foreach ($requirements['required'] as $item): ?>
        <li>
            <strong>
                <?= $item['passed'] ? '✓' : '✗' ?>
                <?= esc($item['name']) ?>
            </strong>
            <div><?= esc($item['message']) ?></div>
        </li>
    <?php endforeach ?>
</ul>

<h2>Recommended</h2>

<ul class="requirements-list">
    <?php foreach ($requirements['recommended'] as $item): ?>
        <li>
            <strong>
                <?= $item['passed'] ? '✓' : '!' ?>
                <?= esc($item['name']) ?>
            </strong>
            <div><?= esc($item['message']) ?></div>
        </li>
    <?php endforeach ?>
</ul>

<?php if ($requirements['canContinue']): ?>
    <p>
        <a href="<?= installer_url('setup/database') ?>" class="button">
            Continue &rarr;
        </a>
    </p>
<?php else: ?>
    <p>
        <strong>
            Some required server requirements are not satisfied.
            Please fix them before continuing.
        </strong>
    </p>

    <p>
        <a href="<?= installer_url('setup/requirements') ?>" class="button">
            Check Again
        </a>
    </p>
<?php endif ?>

<?= $this->endSection() ?>
