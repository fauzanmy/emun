<?php

/**
 * @file app/Views/dashboard/media/show.php
 *
 * @var array<string, mixed> $asset
 */
$used = (int) $asset['usage_count'];
?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>
	<p><a href="<?= url_to('dashboard.media.index') ?>">&larr; Media Gallery</a></p>

	<h1><?= esc($asset['name']) ?></h1>

	<img src="<?= esc($asset['url']) ?>" alt="<?= esc($asset['name']) ?>" style="max-width:320px;height:auto;">

	<table>
		<tr><th>Visibility</th><td><?= esc(ucfirst($asset['access'])) ?></td></tr>
		<tr><th>Source</th><td><?= $asset['source'] === 'manual' ? 'Uploaded' : 'Generated from an original image' ?></td></tr>
		<?php if ($asset['width'] && $asset['height']) : ?>
			<tr><th>Size</th><td><?= (int) $asset['width'] ?>&times;<?= (int) $asset['height'] ?></td></tr>
		<?php endif ?>
		<tr><th>Used by</th><td><?= $used ?> item<?= $used === 1 ? '' : 's' ?></td></tr>
	</table>

	<?php if ($asset['can_manage'] && $asset['locked']) : ?>

		<p><em>A locked item uses this thumbnail, so it cannot be changed or deleted.</em></p>

	<?php elseif ($asset['can_manage']) : ?>

		<h2>Visibility</h2>

		<form action="<?= url_to('dashboard.media.access', $asset['id']) ?>" method="post">
			<?= csrf_field() ?>
			<select name="access">
				<?php foreach (['public' => 'Public: everyone', 'authenticated' => 'Authenticated: any signed-in user', 'private' => 'Private: you and media managers'] as $value => $label) : ?>
					<option value="<?= $value ?>" <?= $asset['access'] === $value ? 'selected' : '' ?>><?= esc($label) ?></option>
				<?php endforeach ?>
			</select>
			<button type="submit">Save visibility</button>
		</form>

		<p><small>The visibility of a thumbnail does not depend on the items that use it: a public item does not publish a private thumbnail.</small></p>

		<h2>Delete</h2>

		<form
			action="<?= url_to('dashboard.media.delete', $asset['id']) ?>"
			method="post"
			onsubmit="return confirm(<?= esc(json_encode(
				'This thumbnail is used by ' . $used . ' item(s). Deleting it removes it from all of them and deletes its files. Original files are not deleted. Continue?'
			), 'attr') ?>);">
			<?= csrf_field() ?>
			<button type="submit">Delete thumbnail</button>
		</form>

		<p><small>Used by <?= $used ?> item<?= $used === 1 ? '' : 's' ?>. Deleting removes the thumbnail from every item and deletes its files. Original files are never deleted.</small></p>

	<?php endif ?>
</section>

<?= $this->endSection() ?>
