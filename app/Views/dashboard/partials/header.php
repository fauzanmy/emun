<?php

/**
 * @file app/Views/dashboard/partials/header.php
 */
?>

<header>

	<div class="menu">
		<?= $this->include('dashboard/partials/menu') ?>
	</div>

	<div class="heroe">

		<h1><?= esc($title ?? 'Dashboard') ?></h1>

		<h2><?= esc(setting('Site.siteTagline')) ?></h2>

	</div>

</header>