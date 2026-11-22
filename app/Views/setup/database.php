<?= $this->extend('setup/layout') ?>

<?= $this->section('content') ?>

<h1>Database Configuration</h1>

<p>
	Enter your database connection details.
	Emun will test the connection before saving the configuration.
</p>

<?php if (! empty($error)): ?>
	<div class="alert alert-error">
		<?= esc($error) ?>
	</div>
<?php endif ?>

<form action="<?= installer_url('setup/database') ?>" method="post">
	<?= csrf_field() ?>

	<div class="form-group">
		<label for="driver">Database Driver</label>

		<select id="driver" name="driver" required>
			<option
				value="MySQLi"
				<?= ($old['driver'] ?? 'MySQLi') === 'MySQLi' ? 'selected' : '' ?>
			>
				MySQL / MariaDB
			</option>

			<option
				value="Postgre"
				<?= ($old['driver'] ?? 'MySQLi') === 'Postgre' ? 'selected' : '' ?>
			>
				PostgreSQL
			</option>
		</select>
	</div>

	<div class="form-group">
		<label for="hostname">Database Hostname</label>
		<input
			type="text"
			id="hostname"
			name="hostname"
			value="<?= esc($old['hostname'] ?? 'localhost') ?>"
			required
		>
	</div>

	<div class="form-group">
		<label for="database">Database Name</label>
		<input
			type="text"
			id="database"
			name="database"
			value="<?= esc($old['database'] ?? '') ?>"
			required
		>
	</div>

	<div class="form-group">
		<label for="username">Database Username</label>
		<input
			type="text"
			id="username"
			name="username"
			value="<?= esc($old['username'] ?? '') ?>"
			required
		>
	</div>

	<div class="form-group">
		<label for="password">Database Password</label>
		<input
			type="password"
			id="password"
			name="password"
			autocomplete="new-password"
		>
	</div>

	<div class="form-group">
		<label for="port">Database Port</label>
		<input
			type="number"
			id="port"
			name="port"
			value="<?= esc(
				$old['port']
				?? (($old['driver'] ?? 'MySQLi') === 'Postgre' ? '5432' : '3306')
			) ?>"
			min="1"
			max="65535"
			required
		>

		<p class="form-help">
			MySQL/MariaDB biasanya menggunakan port 3306.
			PostgreSQL biasanya menggunakan port 5432.
		</p>
	</div>

	<div class="form-actions">
		<a href="<?= installer_url('setup/requirements') ?>" class="button-secondary">
			&larr; Back
		</a>

		<button type="submit" class="button">
			Test Connection &amp; Continue &rarr;
		</button>
	</div>
</form>

<?= $this->endSection() ?>