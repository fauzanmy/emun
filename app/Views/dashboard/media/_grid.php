<?php

/**
 * @file app/Views/dashboard/media/_grid.php
 *
 * @var array<int, array<string, mixed>> $media
 * @var bool $selectable
 */

helper('number');
?>

<?php if ($media === []) : ?>

	<p>No media found.</p>

<?php else : ?>

	<ul style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:1rem;list-style:none;padding:0;">
		<?php foreach ($media as $item) : ?>
			<?php
			$src = url_to('dashboard.items.thumbnail', $item['item_id'])
				. '?v=' . $item['id'];
			?>
			<li>
				<?php if ($selectable) : ?>
					<button
						type="button"
						data-media-id="<?= (int) $item['id'] ?>"
						data-media-name="<?= esc($item['name']) ?>"
						data-media-src="<?= esc($src) ?>"
						style="all:unset;cursor:pointer;display:block;">
				<?php endif ?>

				<img
					src="<?= esc($src) ?>"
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

				<small>From: <?= esc($item['source_item_title']) ?></small>

				<?php if ($selectable) : ?>
					</button>
				<?php endif ?>
			</li>
		<?php endforeach ?>
	</ul>

<?php endif ?>