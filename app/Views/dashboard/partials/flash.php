<?php

/**
 * @file app/Views/dashboard/partials/flash.php
 */
?>

<div class="flash">

	<?php if (session()->getFlashdata('success')) : ?>
		<p>
			<?= esc(session('success')) ?>
		</p>
	<?php endif ?>

	<?php if (session()->getFlashdata('error')) : ?>
		<p>
			<?= esc(session('error')) ?>
		</p>
	<?php endif ?>

	<?php if (session()->getFlashdata('errors')) : ?>
		<ul>
			<?php foreach (session('errors') as $error) : ?>
				<li><?= esc($error) ?></li>
			<?php endforeach ?>
		</ul>
	<?php endif ?>
</div>