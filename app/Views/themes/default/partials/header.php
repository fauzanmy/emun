<?php
/**
 * @file app/Views/theme/default/partials/header.php
 */
?>

<header>

	<div class="menu">
		<?= $this->include(theme_view('partials/menu')) ?>
	</div>

	<div class="heroe">

		<h1><?= esc($title ?? 'Emun') ?></h1>

		<h2><?= esc(setting('Site.siteTagline')) ?></h2>

	</div>

</header>