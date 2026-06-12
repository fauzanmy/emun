<?php
/**
 * @file app/Views/theme/default/home.php
 *
 * @var array<int, array<string, mixed>> $collections
 * @var array<string, mixed> $collection
 */
?>

<?= $this->extend(theme_view('layout')) ?>

<?= $this->section('content') ?>

	<section>

		<form class="search-form"
			method="get"
			action="<?= route_to('emun.search') ?>"
		>
			<input
				type="search"
				name="q"
				placeholder="Search repository..."
			>

			<button type="submit">
				Search
			</button>
		</form>

	</section>

	<section>

		<?php if ($collections === []) : ?>

			<p>No public collections available.</p>

		<?php else : ?>

			<ul>

				<?php foreach ($collections as $collection) : ?>

					<li>

						<strong>
							<a href="<?= route_to(
								'emun.collections.show',
								$collection['slug']
							) ?>">
								<?= esc($collection['name']) ?>
							</a>
							(<?= (int) $collection['item_count'] ?>)
						</strong>

						<?php if (! empty($collection['description'])) : ?>

							<br>

							<?= esc($collection['description']) ?>

						<?php endif ?>

					</li>

				<?php endforeach ?>

			</ul>

		<?php endif ?>
	</section>

<?= $this->endSection() ?>