<?php

/**
 * @file app/Views/dashboard/media/index.php
 *
 * @var array<int, array<string, mixed>> $media
 * @var \CodeIgniter\Pager\Pager $pager
 * @var string $keyword
 * @var bool $selectable
 */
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

	<?= $this->include('dashboard/media/_grid') ?>

	<?= $pager->links() ?>
</section>

<?= $this->endSection() ?>