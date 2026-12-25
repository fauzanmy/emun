<?php

/**
 * @file app/Views/dashboard/users/create.php
 *
 * @var bool $canManageRoles
 * @var array<string, array{title: string, description: string}> $groups
 */

?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>

    <h1>Create User</h1>

    <p>
        <a href="<?= url_to('dashboard.users.index') ?>">
            ← Back to Users
        </a>
    </p>

    <?php if (session('errors')) : ?>

        <div>
            <ul>
                <?php foreach (session('errors') as $error) : ?>
                    <li><?= esc($error) ?></li>
                <?php endforeach ?>
            </ul>
        </div>

    <?php endif ?>

    <form
        action="<?= url_to('dashboard.users.store') ?>"
        method="post"
    >

        <?= csrf_field() ?>

        <p>
            <label for="username">Username</label>
            <br>
            <input
                id="username"
                type="text"
                name="username"
                value="<?= esc(old('username', '', false)) ?>"
                minlength="3"
                maxlength="30"
                autocomplete="username"
                required
            >
        </p>

        <p>
            <label for="email">Email</label>
            <br>
            <input
                id="email"
                type="email"
                name="email"
                value="<?= esc(old('email', '', false)) ?>"
                maxlength="254"
                autocomplete="email"
                required
            >
        </p>

        <p>
            <label for="password">Initial Password</label>
            <br>
            <input
                id="password"
                type="password"
                name="password"
                minlength="<?= esc(config('Auth')->minimumPasswordLength) ?>"
                autocomplete="new-password"
                required
            >
        </p>

        <p>
            <label for="password_confirm">
            Confirm Password
            </label>

            <br>

            <input
            id="password_confirm"
            type="password"
            name="password_confirm"
            autocomplete="new-password"
            required
            >
        </p>

        <?php if ($canManageRoles) : ?>

            <p>
                <label for="group">Role</label>
                <br>

                <select
                    id="group"
                    name="group"
                    required
                >

                    <?php foreach ($groups as $name => $group) : ?>

                        <option
                            value="<?= esc($name) ?>"
                            <?= old('group', 'user') === $name
                                ? 'selected'
                                : '' ?>
                        >
                            <?= esc($group['title']) ?>
                        </option>

                    <?php endforeach ?>

                </select>
            </p>

        <?php endif ?>

        <p>
            <button type="submit">
                Create User
            </button>
        </p>

    </form>

</section>

<?= $this->endSection() ?>