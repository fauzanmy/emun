<?php

/**
 * @file app/Views/dashboard/settings/index.php
 *
 * @var list<string>                                    $groups Groups the current user may manage
 * @var array<string, mixed>                            $values Current values (allowed groups only)
 * @var array<string, array{url: string, custom: bool}> $assets Asset previews
 */

$labels = [
	'general'      => 'General',
	'registration' => 'Users & Registration',
	'footer'       => 'Footer',
	'social'       => 'Social Media',
	'homepage'     => 'Homepage',
	'seo'          => 'SEO',
	'analytics'    => 'Analytics & Tracking',
	'images'       => 'Images',
];

/**
 * Escaped field value: the previous submission when validation failed,
 * otherwise the stored value.
 */
$val = static function (string $key) use ($values): string {
	$old = old($key, null, false);

	return esc((string) ($old ?? ($values[$key] ?? '')));
};

/**
 * Checkbox state. After a failed submit of this group the posted state
 * wins (an unchecked box is simply absent from the request).
 */
$checked = static function (string $group, string $key) use ($values): string {
	$on = old('_group', null, false) === $group
		? old($key, null, false) === '1'
		: (bool) ($values[$key] ?? false);

	return $on ? 'checked' : '';
};

$social = [
	'socialFacebook'  => ['Facebook', 'https://facebook.com/yourpage'],
	'socialInstagram' => ['Instagram', 'https://instagram.com/yourname'],
	'socialTwitter'   => ['X / Twitter', 'https://x.com/yourname'],
	'socialYoutube'   => ['YouTube', 'https://youtube.com/@yourchannel'],
	'socialLinkedin'  => ['LinkedIn', 'https://linkedin.com/company/yourname'],
	'socialThreads'   => ['Threads', 'https://threads.net/@yourname'],
	'socialTiktok'    => ['TikTok', 'https://tiktok.com/@yourname'],
	'socialWhatsApp'  => ['WhatsApp', 'https://wa.me/628123456789'],
	'socialTelegram'  => ['Telegram', 'https://t.me/yourname'],
];

?>

<?= $this->extend('dashboard/baseof') ?>

<?= $this->section('content') ?>

<section class="settings">

	<ul class="settings-tabs">
		<?php foreach ($labels as $key => $label) : ?>
			<?php if (in_array($key, $groups, true)) : ?>
				<li><a href="#<?= esc($key) ?>"><?= esc($label) ?></a></li>
			<?php endif ?>
		<?php endforeach ?>
	</ul>


	<?php if (in_array('general', $groups, true)) : ?>
	<div class="settings-panel" id="general">

		<form
			method="post"
			enctype="multipart/form-data"
			action="<?= url_to('dashboard.settings.save', 'general') ?>"
		>
			<?= csrf_field() ?>
			<input type="hidden" name="_group" value="general">

			<div>
				<label for="siteTitle">Site Title</label>
				<input type="text" id="siteTitle" name="siteTitle" value="<?= $val('siteTitle') ?>"
					minlength="3" maxlength="100" required>
			</div>

			<div>
				<label for="siteTagline">Tagline</label>
				<input type="text" id="siteTagline" name="siteTagline" value="<?= $val('siteTagline') ?>"
					maxlength="255">
			</div>

			<div>
				<label for="siteDesc">Description</label>
				<textarea id="siteDesc" name="siteDesc" maxlength="500"><?= $val('siteDesc') ?></textarea>
				<p class="settings-hint">Also used as the meta description of the site.</p>
			</div>

			<div>
				<label for="contactEmail">Contact Email</label>
				<input type="email" id="contactEmail" name="contactEmail" value="<?= $val('contactEmail') ?>"
					maxlength="254" autocomplete="off">
			</div>

			<div class="settings-asset">
				<label for="siteLogo">Logo</label>

				<div class="settings-preview">
					<img src="<?= esc($assets['siteLogo']['url']) ?>" alt="Current logo" class="settings-preview-logo">
				</div>

				<p class="settings-hint">
					<?= $assets['siteLogo']['custom'] ? 'Using a custom logo.' : 'Using the theme default logo.' ?>
					PNG, JPG or WebP, max 2 MB. Resized to fit 300 × 128 px; the aspect ratio is kept.
				</p>

				<input type="file" id="siteLogo" name="siteLogo" accept="image/png,image/jpeg,image/webp">

				<?php if ($assets['siteLogo']['custom']) : ?>
					<button
						type="submit"
						name="reset_asset"
						value="siteLogo"
						class="button-secondary"
						formnovalidate
						onclick="return confirm('Restore the theme default logo?')"
					>Restore theme default</button>
				<?php endif ?>
			</div>

			<div class="settings-asset">
				<label for="siteFavicon">Favicon</label>

				<div class="settings-preview">
					<img src="<?= esc($assets['siteFavicon']['url']) ?>" alt="Current favicon" class="settings-preview-favicon">
				</div>

				<p class="settings-hint">
					<?= $assets['siteFavicon']['custom'] ? 'Using a custom favicon.' : 'Using the theme default favicon.' ?>
					Upload one square image, at least 192 × 192 px (512 × 512 px recommended), PNG, JPG or WebP,
					max 2 MB. The ICO, PNG, Apple Touch and Android icons are generated automatically.
				</p>

				<input type="file" id="siteFavicon" name="siteFavicon" accept="image/png,image/jpeg,image/webp">

				<?php if ($assets['siteFavicon']['custom']) : ?>
					<button
						type="submit"
						name="reset_asset"
						value="siteFavicon"
						class="button-secondary"
						formnovalidate
						onclick="return confirm('Restore the theme default favicon?')"
					>Restore theme default</button>
				<?php endif ?>
			</div>

			<button type="submit">Save General</button>
		</form>

	</div>
	<?php endif ?>


	<?php if (in_array('registration', $groups, true)) : ?>
	<div class="settings-panel" id="registration">

		<form method="post" action="<?= url_to('dashboard.settings.save', 'registration') ?>">
			<?= csrf_field() ?>
			<input type="hidden" name="_group" value="registration">

			<div class="settings-check">
				<label for="enableRegistration">
					<input type="checkbox" id="enableRegistration" name="enableRegistration" value="1"
						<?= $checked('registration', 'enableRegistration') ?>>
					Allow public registration
				</label>
				<p class="settings-hint">
					When disabled, the public registration page and form are unavailable.
					Accounts can still be created from the Dashboard. New users join the <strong>user</strong> group.
				</p>
			</div>

			<button type="submit">Save Registration</button>
		</form>

	</div>
	<?php endif ?>


	<?php if (in_array('footer', $groups, true)) : ?>
	<div class="settings-panel" id="footer">

		<form method="post" action="<?= url_to('dashboard.settings.save', 'footer') ?>">
			<?= csrf_field() ?>
			<input type="hidden" name="_group" value="footer">

			<div>
				<label for="footerInfo">Footer Information</label>
				<textarea id="footerInfo" name="footerInfo" maxlength="2000"><?= $val('footerInfo') ?></textarea>
			</div>

			<div>
				<label for="copyrightText">Copyright Text</label>
				<input type="text" id="copyrightText" name="copyrightText" value="<?= $val('copyrightText') ?>"
					maxlength="255">
				<p class="settings-hint">Leave empty to use “© year Site Title”.</p>
			</div>

			<button type="submit">Save Footer</button>
		</form>

	</div>
	<?php endif ?>


	<?php if (in_array('social', $groups, true)) : ?>
	<div class="settings-panel" id="social">

		<form method="post" action="<?= url_to('dashboard.settings.save', 'social') ?>">
			<?= csrf_field() ?>
			<input type="hidden" name="_group" value="social">

			<p class="settings-hint">Full https:// URLs only. Leave empty to hide a link.</p>

			<?php foreach ($social as $key => [$label, $placeholder]) : ?>
				<div>
					<label for="<?= esc($key) ?>"><?= esc($label) ?></label>
					<input type="url" id="<?= esc($key) ?>" name="<?= esc($key) ?>" value="<?= $val($key) ?>"
						placeholder="<?= esc($placeholder) ?>" maxlength="500" pattern="https://.*">
				</div>
			<?php endforeach ?>

			<button type="submit">Save Social Media</button>
		</form>

	</div>
	<?php endif ?>


	<?php if (in_array('homepage', $groups, true)) : ?>
	<div class="settings-panel" id="homepage">

		<form method="post" action="<?= url_to('dashboard.settings.save', 'homepage') ?>">
			<?= csrf_field() ?>
			<input type="hidden" name="_group" value="homepage">

			<div class="settings-check">
				<label for="showRecentItems">
					<input type="checkbox" id="showRecentItems" name="showRecentItems" value="1"
						<?= $checked('homepage', 'showRecentItems') ?>>
					Show recent items
				</label>
			</div>

			<div>
				<label for="recentItems">Number of Recent Items</label>
				<input type="number" id="recentItems" name="recentItems" min="1" max="50"
					value="<?= $val('recentItems') ?>" required>
				<p class="settings-hint">Allowed range: 1–50.</p>
			</div>

			<div class="settings-check">
				<label for="showCollections">
					<input type="checkbox" id="showCollections" name="showCollections" value="1"
						<?= $checked('homepage', 'showCollections') ?>>
					Show collections
				</label>
			</div>

			<div class="settings-check">
				<label for="showSearchForm">
					<input type="checkbox" id="showSearchForm" name="showSearchForm" value="1"
						<?= $checked('homepage', 'showSearchForm') ?>>
					Show search form
				</label>
			</div>

			<button type="submit">Save Homepage</button>
		</form>

	</div>
	<?php endif ?>


	<?php if (in_array('seo', $groups, true)) : ?>
	<div class="settings-panel" id="seo">

		<form
			method="post"
			enctype="multipart/form-data"
			action="<?= url_to('dashboard.settings.save', 'seo') ?>"
		>
			<?= csrf_field() ?>
			<input type="hidden" name="_group" value="seo">

			<div class="settings-check">
				<label for="allowIndexing">
					<input type="checkbox" id="allowIndexing" name="allowIndexing" value="1"
						<?= $checked('seo', 'allowIndexing') ?>>
					Allow search engines to index this site
				</label>
			</div>

			<div class="settings-asset">
				<label for="ogImage">Open Graph Image</label>

				<div class="settings-preview">
					<img src="<?= esc($assets['ogImage']['url']) ?>" alt="Current Open Graph image" class="settings-preview-og">
				</div>

				<p class="settings-hint">
					<?= $assets['ogImage']['custom'] ? 'Using a custom image.' : 'Using the theme default image.' ?>
					Recommended 1200 × 630 px (about 1.91:1), JPG or PNG, max 5 MB. Minimum 600 × 315 px.
					Used as the fallback when an item or collection has no image of its own.
				</p>

				<input type="file" id="ogImage" name="ogImage" accept="image/png,image/jpeg">

				<?php if ($assets['ogImage']['custom']) : ?>
					<button
						type="submit"
						name="reset_asset"
						value="ogImage"
						class="button-secondary"
						formnovalidate
						onclick="return confirm('Restore the theme default Open Graph image?')"
					>Restore theme default</button>
				<?php endif ?>
			</div>

			<button type="submit">Save SEO</button>
		</form>

	</div>
	<?php endif ?>


	<?php if (in_array('analytics', $groups, true)) : ?>
	<div class="settings-panel" id="analytics">

		<form method="post" action="<?= url_to('dashboard.settings.save', 'analytics') ?>">
			<?= csrf_field() ?>
			<input type="hidden" name="_group" value="analytics">

			<p class="settings-warning" role="note">
				This code is printed as-is on every public page and runs in your visitors’ browsers.
				Only paste code from providers you trust.
			</p>

			<div>
				<label for="trackingCode">Tracking Code</label>
				<textarea id="trackingCode" name="trackingCode" class="settings-code" maxlength="10000"
					spellcheck="false" autocomplete="off"><?= $val('trackingCode') ?></textarea>
			</div>

			<button type="submit">Save Analytics</button>
		</form>

	</div>
	<?php endif ?>

	<?php if (in_array('images', $groups, true)) : ?>
	<div class="settings-panel" id="images">
		<form method="post" action="<?= url_to('dashboard.settings.save', 'images') ?>">
			<?= csrf_field() ?>
			<input type="hidden" name="_group" value="images">

			<h2>Image Sizes</h2>
			<p class="settings-hint">Configure dimensions for the Small, Medium, and Large variants generated for newly uploaded images.</p>

			<?php foreach ([
				'small' => ['Small', 's', 'Center crop'],
				'medium' => ['Medium', 'm', 'Preserve aspect ratio'],
				'large' => ['Large', 'l', 'Preserve aspect ratio'],
			] as $variant => [$label, $suffix, $behavior]) : ?>
				<div class="settings-check">
					<label>
						<input type="checkbox" name="<?= esc($variant) ?>Enabled" value="1"
							<?= old('_group', null, false) === 'images'
								? (old($variant . 'Enabled', null, false) === '1' ? 'checked' : '')
								: (! empty($imageSettings['variants'][$variant]['enabled']) ? 'checked' : '') ?>>
						<?= esc($label) ?>
					</label>
					<p class="settings-hint"><?= esc($behavior) ?> · Filename suffix: -<?= esc($suffix) ?></p>
					<div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
						<div>
							<label for="<?= esc($variant) ?>Width">Width (px)</label>
							<input type="number" id="<?= esc($variant) ?>Width" name="<?= esc($variant) ?>Width" min="1" max="4096" required
								value="<?= esc((string) (old($variant . 'Width', null, false) ?? $imageSettings['variants'][$variant]['width'])) ?>">
						</div>
						<div>
							<label for="<?= esc($variant) ?>Height">Height (px)</label>
							<input type="number" id="<?= esc($variant) ?>Height" name="<?= esc($variant) ?>Height" min="1" max="4096" required
								value="<?= esc((string) (old($variant . 'Height', null, false) ?? $imageSettings['variants'][$variant]['height'])) ?>">
						</div>
					</div>
				</div>
			<?php endforeach ?>

			<h2>Image Quality</h2>
			<div>
				<label for="webpQuality">WebP Quality (1–100)</label>
				<input type="number" id="webpQuality" name="webpQuality" min="1" max="100" required
					value="<?= esc((string) (old('webpQuality', null, false) ?? $imageSettings['quality']['webp'])) ?>">
			</div>
			<div>
				<label for="jpegQuality">JPEG Fallback Quality (1–100)</label>
				<input type="number" id="jpegQuality" name="jpegQuality" min="1" max="100" required
					value="<?= esc((string) (old('jpegQuality', null, false) ?? $imageSettings['quality']['jpeg'])) ?>">
			</div>

			<div class="settings-check">
				<label>
					<input type="checkbox" name="imageSharpen" value="1"
						<?= old('_group', null, false) === 'images'
							? (old('imageSharpen', null, false) === '1' ? 'checked' : '')
							: (! empty($imageSettings['sharpen']) ? 'checked' : '') ?>>
					Mild sharpening
				</label>
				<p class="settings-hint">Applied only to variants scaled down from a larger image, to restore detail lost in resizing. Images kept at their original size are not sharpened.</p>
			</div>

			<button type="submit">Save Image Settings</button>
		</form>
	</div>
	<?php endif ?>

</section>

<script>
(function () {
	var root = document.querySelector('.settings');

	if (!root) { return; }

	var panels = root.querySelectorAll('.settings-panel');
	var links  = root.querySelectorAll('.settings-tabs a');

	if (panels.length < 2) { return; }

	function activate(id) {
		var known = false;

		panels.forEach(function (panel) {
			if (panel.id === id) { known = true; }
		});

		if (!known) { id = panels[0].id; }

		panels.forEach(function (panel) {
			panel.classList.toggle('is-active', panel.id === id);
		});

		links.forEach(function (link) {
			if (link.getAttribute('href') === '#' + id) {
				link.setAttribute('aria-current', 'page');
			} else {
				link.removeAttribute('aria-current');
			}
		});
	}

	root.classList.add('settings--tabs');
	activate(window.location.hash.slice(1));

	links.forEach(function (link) {
		link.addEventListener('click', function (event) {
			event.preventDefault();

			var id = link.getAttribute('href').slice(1);

			history.replaceState(null, '', '#' + id);
			activate(id);
		});
	});

	window.addEventListener('hashchange', function () {
		activate(window.location.hash.slice(1));
	});
})();
</script>

<?= $this->endSection() ?>