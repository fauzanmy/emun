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
				<th>License</th>
				<th>Status</th>
				<th>Action</th>
			</tr>
		</thead>

		<tbody>

			<?php foreach ($themes as $theme) : ?>

				<tr>

					<td>
						<img
							src="<?= route_to(
										'themes.screenshot',
										$theme['slug']
									) ?>"
							alt="<?= esc($theme['name']) ?>" width="200">

						<div>

							<strong>
								<?= esc($theme['name']) ?>
							</strong>

							<?php if (! empty($theme['description'])) : ?>

								<br>

								<small>
									<?= esc(
										$theme['description']
									) ?>
								</small>

							<?php endif; ?>

						</div>
					</td>

					<td>
						<?= esc($theme['version']) ?>
					</td>

					<td>
						<?= esc($theme['author'] ?? '-') ?>

						<?php if (
							! empty($theme['homepage'])
						) : ?>

							<br>

							<small>

								<a
									href="<?= esc(
												$theme['homepage']
											) ?>"
									target="_blank">
									Homepage
								</a>

							</small>

						<?php endif; ?>
					</td>
					
					<td>

						<?= esc(
							$theme['license']
								?? '-'
						) ?>

					</td>

					<td>

						<?php if ($activeTheme === $theme['slug']) : ?>

							Active

						<?php else : ?>

							Inactive

						<?php endif; ?>

					</td>

					<td>

						<?php if ($activeTheme === $theme['slug']) : ?>

							<button
								type="button"
								disabled>
								Activated
							</button>

						<?php elseif ($theme['slug'] === 'default') : ?>

							<button
								type="button"
								disabled>
								Protected
							</button>

						<?php else : ?>

							<div
								style="
				display:flex;
				gap:.5rem;
				align-items:center;
			">

								<form
									method="post"
									action="<?= route_to(
												'themes.activate',
												$theme['slug']
											) ?>">

									<?= csrf_field() ?>

									<button type="submit">
										Activate
									</button>

								</form>

								<form
									method="post"
									action="<?= route_to(
												'themes.delete',
												$theme['slug']
											) ?>"
									onsubmit="
					return confirm(
						'Delete this theme?'
					);
				">

									<?= csrf_field() ?>

									<button type="submit">
										Delete
									</button>

								</form>

							</div>

						<?php endif; ?>

					</td>

				</tr>

			<?php endforeach; ?>

		</tbody>
	</table>
</section>

<section>
	<h2>Install Theme</h2>

	<form class="search-form"
		method="post"
		enctype="multipart/form-data"
		action="<?= route_to('themes.install') ?>">

		<?= csrf_field() ?>

		<input
			type="file"
			name="theme_zip"
			accept=".zip"
			required>

		<button type="submit">
			Upload Theme
		</button>

	</form>
</section>
<?= $this->endSection() ?>