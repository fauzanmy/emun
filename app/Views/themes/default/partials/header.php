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

		<h1><?= esc(setting('Site.siteTitle')) ?></h1>

		<h2><?= esc(setting('Site.siteTagline')) ?></h2>

		<p><?= esc(setting('Site.siteDesc')) ?></p>

	</div>

</header>