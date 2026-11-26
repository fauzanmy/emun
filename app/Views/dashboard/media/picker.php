<?php

/**
 * @file app/Views/dashboard/media/picker.php
 *
 * HTML fragment loaded into the picker dialog.
 *
 * @var array<int, array<string, mixed>> $media
 * @var \CodeIgniter\Pager\Pager $pager
 * @var string $keyword
 * @var bool $selectable
 */
?>

<form
	data-media-search
	action="<?= url_to('dashboard.media.picker') ?>"
	method="get">
	<input
		type="search"
		name="q"
		value="<?= esc($keyword) ?>"
		placeholder="Search by file name">
	<button type="submit">Search</button>
</form>

<?= $this->include('dashboard/media/_grid') ?>

<?= $pager->links() ?>