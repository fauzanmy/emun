<?php
/**
 * @file app/Views/theme/default/partials/head.php
 */

	$pageTitle = trim((string) ($pageTitle ?? ''));

	$siteTitle = setting('Site.siteTitle')?? 'Emun Repository';

	$siteTagline = setting('Site.siteTagline')?? '';
?>

<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>

	<?php if ($pageTitle !== '') : ?>

		<?= esc($pageTitle) ?>
		-
		<?= esc($siteTitle) ?>

	<?php elseif ($siteTagline !== '') : ?>

		<?= esc($siteTagline) ?>
		-
		<?= esc($siteTitle) ?>

	<?php else : ?>

		<?= esc($siteTitle) ?>

	<?php endif ?>

</title>

<link rel="shortcut icon" type="image/png" href="/favicon.ico">
<link rel="stylesheet" href="<?= base_url('dashboard/css/style.css') ?>">