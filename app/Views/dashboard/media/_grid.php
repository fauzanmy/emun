<?php

/**
 * @file app/Views/dashboard/media/_grid.php
 *
 * @var array<int, array<string, mixed>> $media
 * @var bool $selectable
 */
?>

<?php if ($media === []) : ?>

	<p>No media found.</p>

<?php else : ?>

	<ul style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:1rem;list-style:none;padding:0;">
		<?php foreach ($media as $asset) : ?>
			<li>
				<?php if ($selectable) : ?>
					<button
						type="button"
						data-media-id="<?= (int) $asset['id'] ?>"
						data-media-name="<?= esc($asset['name']) ?>"
						data-media-src="<?= esc($asset['url']) ?>"
						style="all:unset;cursor:pointer;display:block;">
				<?php else : ?>
					<a href="<?= url_to('dashboard.media.show', $asset['id']) ?>" style="display:block;">
				<?php endif ?>

				<img
					src="<?= esc($asset['url']) ?>"
					alt="<?= esc($asset['name']) ?>"
					loading="lazy"
					style="width:100%;height:140px;object-fit:cover;">

				<br>

				<strong><?= esc($asset['name']) ?></strong>

				<br>

				<small>
					<?= esc(ucfirst($asset['access'])) ?>
					<?php if ($asset['width'] && $asset['height']) : ?>
						&middot; <?= (int) $asset['width'] ?>&times;<?= (int) $asset['height'] ?>
					<?php endif ?>
				</small>

				<br>

				<small>
					Used by <?= (int) $asset['usage_count'] ?>
					item<?= (int) $asset['usage_count'] === 1 ? '' : 's' ?>
				</small>

				<?php if ($selectable) : ?>
					</button>
				<?php else : ?>
					</a>
				<?php endif ?>
			</li>
		<?php endforeach ?>
	</ul>

<?php endif ?>
