<?php

/**
 * @file app/Views/dashboard/users/index.php
 *
 * @var array<int, \CodeIgniter\Shield\Entities\User> $users
 * @var \CodeIgniter\Pager\Pager $pager
 * @var array<string, array{title: string, description: string}> $groups
 * @var string $search
 * 
 */

?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>

	<h2>Users</h2>

	<p>Manage user accounts and access information.</p>


	<?php if (auth()->user()->can('users.create')) : ?>

		<p>
			<a href="<?= url_to('dashboard.users.create') ?>">
				Create User
			</a>
		</p>

	<?php endif ?>

	<form action="<?= url_to('dashboard.users.index') ?>" method="get">

		<label for="user-search">Search users</label>

		<input
			type="search"
			id="user-search"
			name="q"
			value="<?= esc($search) ?>"
			placeholder="Search username or email..."
		>

		<button type="submit">
			Search
		</button>

		<?php if ($search !== '') : ?>
			<a href="<?= url_to('dashboard.users.index') ?>">
				Clear
			</a>
		<?php endif ?>

	</form>

	<?php if ($users === []) : ?>

		<?php if ($search !== '') : ?>

			<p>No users found matching "<?= esc($search) ?>".</p>
			
		<?php else : ?>
			<p>No users found.</p>
		<?php endif ?>

	<?php else : ?>

		<table class="modern-table">

			<thead>
				<tr>
					<th>ID</th>
					<th>User</th>
					<th>Role</th>
					<th>Status</th>
					<th>Created</th>
				</tr>
			</thead>

			<tbody>

				<?php foreach ($users as $user) : ?>

					<tr>

						<td>
							<?= esc($user->id) ?>
						</td>

						<td>
							<strong>
								<?= esc($user->username) ?>
							</strong>

							<br>

							<?= esc($user->email ?? '-') ?>
						</td>

						<td>

							<?php
							$userGroups = $user->getGroups() ?? [];
							?>

							<?php if ($userGroups !== []) : ?>

								<?php foreach ($userGroups as $group) : ?>

									<?= esc(
										$groups[$group]['title']
										?? ucfirst($group)
									) ?>

								<?php endforeach ?>

							<?php else : ?>

								-

							<?php endif ?>

						</td>

						<td>

							<?php if ($user->active) : ?>

								Active

							<?php else : ?>

								Inactive

							<?php endif ?>

						</td>

						<td>
							<?= esc(
								$user->created_at?->toDateString() ?? '-'
							) ?>
						</td>

					</tr>

				<?php endforeach ?>

			</tbody>

		</table>

		<?= $pager->links() ?>

	<?php endif ?>

</section>

<?= $this->endSection() ?>
