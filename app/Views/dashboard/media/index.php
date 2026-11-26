<?php

/**
 * @file app/Views/dashboard/media/index.php
 *
 * @var array<int, array<string, mixed>> $media
 * @var \CodeIgniter\Pager\Pager $pager
 * @var string $keyword
 */

helper('number');
?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>
	<h1>Media Library</h1>

	<form action="<?= url_to('dashboard.media.index') ?>" method="get">
		<input
			type="search"
			name="q"
			value="<?= esc($keyword) ?>"
			placeholder="Search by file name">
		<button type="submit">Search</button>

		<?php if ($keyword !== '') : ?>
			<a href="<?= url_to('dashboard.media.index') ?>">Reset</a>
		<?php endif ?>
	</form>

	<?php if ($media === []) : ?>

		<p>No media found.</p>

	<?php else : ?>

		<ul style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:1rem;list-style:none;padding:0;">
			<?php foreach ($media as $item) : ?>
				<li>
					<img
						src="<?= esc(
							url_to('dashboard.items.thumbnail', $item['item_id'])
							. '?v=' . $item['id']
						) ?>"
						alt="<?= esc($item['name']) ?>"
						loading="lazy"
						style="width:100%;height:140px;object-fit:cover;">

					<br>

					<strong><?= esc($item['name']) ?></strong>

					<br>

					<small>
						<?= esc(number_to_size($item['file_size'], 1)) ?>
						<?php if ($item['width'] && $item['height']) : ?>
							&middot; <?= (int) $item['width'] ?>&times;<?= (int) $item['height'] ?>
						<?php endif ?>
					</small>

					<br>

					<small>
						Used by <?= (int) $item['usage_count'] ?>
						item<?= (int) $item['usage_count'] === 1 ? '' : 's' ?>
					</small>

					<br>

					<small>
						From: <?= esc($item['source_item_title']) ?>
					</small>
				</li>
			<?php endforeach ?>
		</ul>

		<?= $pager->links() ?>

	<?php endif ?>
</section>

<?= $this->endSection() ?>