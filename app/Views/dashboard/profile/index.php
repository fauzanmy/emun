
<?php

/**
 * @file app/Views/dashboard/profile/index.php
 *
 * @var \CodeIgniter\Shield\Entities\User $user
 */

?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>

	<h2>Profile</h2>

	<p>Manage your account information.</p>

	<?php $errors = session('errors') ?? []; ?>

	<?php if ($errors !== []) : ?>
		<div class="flash">
			<ul>
				<?php foreach ($errors as $error) : ?>
					<li><?= esc($error) ?></li>
				<?php endforeach ?>
			</ul>
		</div>
	<?php endif ?>

	<!-- Profile Information -->

	<section>

		<h3>Profile Information</h3>

		<form method="post" action="<?= url_to('dashboard.profile.update') ?>">

			<?= csrf_field() ?>

			<div>
				<label for="username">Username</label>

				<input
					type="text"
					id="username"
					name="username"
					value="<?= esc(old('username', $user->username, false)) ?>"
					required
				>
			</div>

			<div>
				<label for="email">Email Address</label>

				<input
					type="email"
					id="email"
					value="<?= esc($user->email) ?>"
					disabled
				>

				<p>Email address is used for login and cannot be changed here.</p>
			</div>

			<button type="submit">
				Save Profile
			</button>

		</form>

	</section>

	<!-- Change Password -->

	<section>

		<h3>Change Password</h3>

		<form method="post" action="<?= url_to('dashboard.profile.password') ?>">

			<?= csrf_field() ?>

			<div>
				<label for="currentPassword">Current Password</label>

				<input
					type="password"
					id="currentPassword"
					name="currentPassword"
					autocomplete="current-password"
					required
				>
			</div>

			<div>
				<label for="newPassword">New Password</label>

				<input
					type="password"
					id="newPassword"
					name="newPassword"
					autocomplete="new-password"
					required
				>
			</div>

			<div>
				<label for="confirmPassword">Confirm New Password</label>

				<input
					type="password"
					id="confirmPassword"
					name="confirmPassword"
					autocomplete="new-password"
					required
				>
			</div>

			<button type="submit">
				Update Password
			</button>

		</form>

	</section>

</section>

<?= $this->endSection() ?>
