<?php
/**
 * @file app/Views/dashboard/themes/index.php
 * 
 * @var array<int, array<string, mixed>> $themes
 * @var array<int, array<string, mixed>> $activeTheme
 */
?>


<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>
	<h1>Themes</h1>
	<table>
		<thead>
			<tr>
				<th>Name</th>
				<th>Version</th>
				<th>Author</th>
				<th>Status</th>
				<th>Action</th>
			</tr>
		</thead>

		<tbody>

		<?php foreach ($themes as $theme) : ?>

			<tr>

				<td>
					<?= esc($theme['name']) ?>
				</td>

				<td>
					<?= esc($theme['version']) ?>
				</td>

				<td>
					<?= esc($theme['author'] ?? '-') ?>
				</td>

				<td>

					<?php if ($activeTheme === $theme['slug']) : ?>

						Active

					<?php else : ?>

						Inactive

					<?php endif; ?>

				</td>

				<td>

					<?php if ($activeTheme !== $theme['slug']) : ?>

						<form
							method="post"
							action="<?= route_to(
								'themes.activate',
								$theme['slug']
							) ?>"
						>

							<?= csrf_field() ?>

							<button type="submit">
								Activate
							</button>

						</form>
					<?php else : ?>
						<button	type="button" disabled>
							Activated
						</button>
					<?php endif; ?>

				</td>

			</tr>

		<?php endforeach; ?>

		</tbody>
	</table>
</section>
<?= $this->endSection() ?>