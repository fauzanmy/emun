<?php

/**
 * @file app/Views/dashboard/partials/flash.php
 */

$success = session()->getFlashdata('success');
$warning = session()->getFlashdata('warning');
$error   = session()->getFlashdata('error');
$errors  = session()->getFlashdata('errors');

?>

<div class="flash">

    <?php if ($success) : ?>
        <p class="flash-success" role="status">
            <?= esc($success) ?>
        </p>
    <?php endif ?>

    <?php if ($warning) : ?>
        <p class="flash-warning" role="alert">
            <?= esc($warning) ?>
        </p>
    <?php endif ?>

    <?php if ($error) : ?>
        <p class="flash-error" role="alert">
            <?= esc($error) ?>
        </p>
    <?php endif ?>

    <?php if (is_array($errors) && $errors !== []) : ?>
        <ul class="flash-errors" role="alert">
            <?php foreach ($errors as $message) : ?>
                <li><?= esc($message) ?></li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>

</div>