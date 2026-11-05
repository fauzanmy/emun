<?php
/**
 * @file app/Views/theme/default/home.php
 *
 * @var array<int, array<string, mixed>> $collections
 * @var array<string, mixed> $collection
 * @var array<int, array<string, mixed>> $recentItems
 */
?>

<?= $this->extend(theme_view('layout')) ?>

<?= $this->section('content') ?>

	<div>

		<form class="search-form"
			method="get"
			action="<?= url_to('emun.search') ?>"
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

	</div>

	<div>

		<?php if ($collections === []) : ?>

			<p>No public collections available.</p>

		<?php else : ?>

			<ul>

				<?php foreach ($collections as $collection) : ?>

					<li>

						<strong>
							<a href="<?= url_to(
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
	</div>

		<section>

		<h2>Recent Items</h2>

		<?php if ($recentItems === []) : ?>

			<p>No recent items available.</p>

		<?php else : ?>

			<ul>

				<?php foreach ($recentItems as $item) : ?>

					<li>

						<?php if (! empty($item['thumbnail'])) : ?>

							<div class="item-thumbnail">
								<img
									src="<?= url_to('emun.items.thumbnail', $item['id']) ?>"
									alt="<?= esc($item['title']) ?>"
									loading="lazy"
								>
							</div>

						<?php endif ?>

						<h3>
							<a href="<?= url_to(
								'emun.items.show',
								$item['slug'] ?: $item['ulid']
							) ?>">
								<?= esc($item['title']) ?>
							</a>
						</h3>

						<?php if (! empty($item['creator'])) : ?>
							<p><?= esc($item['creator']) ?></p>
						<?php endif ?>

						<p>
							Collection:
							<a href="<?= url_to(
								'emun.collections.show',
								$item['collection_slug']
							) ?>">
								<?= esc($item['collection_name']) ?>
							</a>
						</p>

						<?php if (! empty($item['created_at'])) : ?>
							<p>
								Added:
								<?= esc(date(
									'M j, Y',
									strtotime($item['created_at'])
								)) ?>
							</p>
						<?php endif ?>

					</li>

				<?php endforeach ?>

			</ul>

		<?php endif ?>

	</section>

<?= $this->endSection() ?>