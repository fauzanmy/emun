<?php
/**
 * @file app/Views/dashboard/settings/index.php
 */

/** @var string $siteTitle */
/** @var string $siteTagline */
/** @var string $siteDesc */
/** @var string $siteLogo */
/** @var string $siteFavicon */

?>


<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>

	<h2>Settings</h2>

	<form method="post" action="<?= route_to('dashboard.settings.save') ?>">

		<?= csrf_field() ?>

	<div>
		<label>Site Title</label>

		<input
			type="text"
			name="siteTitle"
			value="<?= old('siteTitle', $siteTitle) ?>"
		>
	</div>

	<div>
		<label>Tagline</label>

		<input
			type="text"
			name="siteTagline"
			value="<?= old('siteTagline', $siteTagline) ?>"
		>
	</div>

	<div>
		<label>Description</label>

		<textarea name="siteDesc"><?= old('siteDesc', $siteDesc) ?></textarea>
	</div>

	<div>
		<label>Logo URL</label>

		<input
			type="text"
			name="siteLogo"
			value="<?= old('siteLogo', $siteLogo) ?>"
		>
	</div>

	<div>
		<label>Favicon URL</label>

		<input
			type="text"
			name="siteFavicon"
			value="<?= old('siteFavicon', $siteFavicon) ?>"
		>
	</div>

		<button type="submit">
			Save
		</button>

	</form>
</section>
<?= $this->endSection() ?>