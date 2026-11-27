<?php
/**
 * @file app/Views/themes/default/partials/head.php
 */

	$pageTitle = trim((string) ($pageTitle ?? ''));
    $seo       = is_array($seo ?? null) ? $seo : [];

	$siteTitle = setting('Site.siteTitle') ?? 'Emun Repository';
	$siteTagline = setting('Site.siteTagline') ?? '';

	$criticalCssPath = FCPATH . 'themes/default/css/critical.css';
?>

<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<script>(function(){const e=localStorage.getItem("theme"),t=e?e==="dark":matchMedia("(prefers-color-scheme: dark)").matches;document.documentElement.setAttribute("data-theme",t?"dark":"light")})();</script>

<title>
    <?php if ($pageTitle !== '') : ?>
        <?= esc($pageTitle) ?> - <?= esc($siteTitle) ?>
    <?php elseif ($siteTagline !== '') : ?>
        <?= esc($siteTagline) ?> - <?= esc($siteTitle) ?>
    <?php else : ?>
        <?= esc($siteTitle) ?>
    <?php endif ?>
</title>

<?php if (is_file($criticalCssPath)) : ?>
	<style>
 		<?= file_get_contents($criticalCssPath) ?>
	</style>
<?php endif ?>

<?= $this->renderSection('styles') ?>

<script type="module" src="<?= theme_asset('js/main-module.js') ?>"></script>

<link rel="preload" href="<?= theme_asset('css/style.css') ?>" as="style" onload="this.onload=null;this.rel='stylesheet'">
<noscript>
    <link rel="stylesheet" href="<?= theme_asset('css/style.css') ?>">
</noscript>

<?= site_head_tags(['title' => $pageTitle !== '' ? $pageTitle : $siteTitle] + $seo) ?>

<?= site_tracking_code() ?>