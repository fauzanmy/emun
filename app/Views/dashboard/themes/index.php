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

	<?php foreach ($themes as $theme) : ?>

		<article
			style="
				margin-bottom:3rem;
				max-width:320px;
			">

			<?php if (! empty($theme['screenshot'])) : ?>

				<img
					src="<?= route_to(
								'themes.screenshot',
								$theme['slug']
							) ?>"
					alt="<?= esc(
								$theme['name']
							) ?>"
					style="
						width:100%;
						height:auto;
						display:block;
					">

			<?php endif; ?>

			<h3>
				<?= esc(
					$theme['name']
				) ?>
			</h3>

			<?php if (! empty($theme['description'])) : ?>

				<p>
					<?= esc(
						$theme['description']
					) ?>
				</p>

			<?php endif; ?>

			<p>
				<strong>Version:</strong>
				<?= esc(
					$theme['version']
				) ?>
			</p>

			<p>
				<strong>Author:</strong>
				<?= esc(
					$theme['author']
						?? '-'
				) ?>
			</p>

			<p>
				<strong>License:</strong>
				<?= esc(
					$theme['license']
						?? '-'
				) ?>
			</p>

			<?php if (! empty($theme['homepage'])) : ?>

				<p>

					<a
						href="<?= esc(
									$theme['homepage']
								) ?>"
						target="_blank">
						Homepage
					</a>

				</p>

			<?php endif; ?>

			<p>

				<strong>Status:</strong>

				<?= $activeTheme === $theme['slug']
					? 'Active'
					: 'Inactive' ?>

			</p>

			<div
				style="
		display:flex;
		gap:.5rem;
		flex-wrap:wrap;
	">

				<?php if (
					$activeTheme === $theme['slug']
				) : ?>

					<button
						type="button"
						disabled>
						Activated
					</button>

				<?php else : ?>

					<form
						method="post"
						action="<?= route_to(
									'themes.activate',
									$theme['slug']
								) ?>">

						<?= csrf_field() ?>

						<button
							type="submit">
							Activate
						</button>

					</form>

					<?php if (
						$theme['slug'] !== 'default'
					) : ?>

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

							<button
								type="submit">
								Delete
							</button>

						</form>

					<?php endif; ?>

				<?php endif; ?>

			</div>

		</article>

	<?php endforeach; ?>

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