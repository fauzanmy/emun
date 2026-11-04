<?php

/**
 * app/Views/dashboard/settings/index.php
 * 
 * @var string $siteTitle
 * @var string $siteTagline
 * @var string $siteDesc
 * @var string $siteLogo
 * @var string $siteFavicon 
 * @var int $recentItems 
 */

?>


<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section>

	<h2>Settings</h2>

	<form method="post" action="<?= url_to('dashboard.settings.save') ?>">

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

	<div>
		<label for="recentItems">
			Number of Recent Items
		</label>

		<input
			type="number"
			id="recentItems"
			name="recentItems"
			min="1"
			max="50"
			value="<?= old('recentItems', $recentItems) ?>"
			required
		>

		<p>
			Maximum number of recent items displayed on the homepage.
			Allowed range: 1-50.
		</p>
	</div>

		<button type="submit">
			Save
		</button>

	</form>
</section>
<?= $this->endSection() ?>