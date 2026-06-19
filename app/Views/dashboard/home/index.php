<?php

/**
 * @file app/Views/dashboard/home/index.php
 */
?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>
	
	<h2><?=  esc(setting('Site.siteTitle')) ?></h2>


	<p>
		Welcome to Emun Repository & Digital Asset Management.
	</p>

	<p>
		Use the navigation menu above to manage collections and items.
	</p>
</section>

<?= $this->endSection() ?>