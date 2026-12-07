<?php
/**
 * @file app/Views/themes/default/partials/footer.php
 */

$siteTitle   = trim((string) setting('Site.siteTitle'));
$siteTagline = trim((string) setting('Site.siteTagline'));
$siteDesc    = trim((string) setting('Site.siteDesc'));
$footerInfo  = site_footer_info();
$socialLinks = site_social_links();

$theme = setting('Emun.theme') ?: config('Emun')->theme;

$hasAbout = $siteTitle !== ''
	|| $siteTagline !== ''
	|| $siteDesc !== ''
	|| $footerInfo !== ''
	|| $socialLinks !== [];

	// Icon ids in icons/social.svg. By default the id is the setting key without
	// the "social" prefix, in lower case (socialFacebook -> facebook).
	// Add an entry only when a symbol has a different id.
	$socialIconOverrides = [
		'socialTwitter' => 'twitter-x',
	];
?>
<!-- Footer -->
<footer class="site-footer mt-auto pt-8">

	<div class="border-t border-gray-500/30 pt-4 mb-2">

		<?php if ($hasAbout) : ?>
			<div class="text-sm space-y-1.5">

				<?php if ($siteTitle !== '') : ?>
					<h3 class="site-title font-semibold text-lg"><a href="<?= url_to('emun.home') ?>"><?= esc($siteTitle) ?></a>
					</h3>
				<?php endif ?>

				<?php if ($siteTagline !== '') : ?>
					<p class="site-tagline italic"><?= esc($siteTagline) ?></p>
				<?php endif ?>

				<?php if ($siteDesc !== '') : ?>
					<p class="site-description pt-1"><?= esc($siteDesc) ?></p>
				<?php endif ?>

				<?php if ($footerInfo !== '') : ?>
					<p class="site-info"><?= nl2br(esc($footerInfo)) ?></p>
				<?php endif ?>

				<?php if ($socialLinks !== []) : ?>
					<ul class="media-social flex gap-x-2.5 py-2 flex-nowrap whitespace-nowrap overflow-x-auto scrollbar-thin">
						<?php foreach ($socialLinks as $link) : ?>
							<?php
							$icon = $socialIconOverrides[$link['key']]
								?? strtolower(substr($link['key'], strlen('social')));
							?>
							<li>
								<a
									class="flex items-center gap-x-1.5"
									href="<?= esc($link['url']) ?>"
									target="_blank"
									rel="nofollow noopener noreferrer me"
								>
									<svg class="size-4" aria-hidden="true">
										<use href="<?= esc(theme_asset('icons/social.svg#' . $icon)) ?>"></use>
									</svg>
									<?= esc($link['label']) ?>
								</a>
							</li>
						<?php endforeach ?>
					</ul>
				<?php endif ?>

			</div>
		<?php endif ?>

	</div>

	<div class="text-xs flex items-center flex-nowrap whitespace-nowrap overflow-x-auto gap-x-2 pb-1 scrollbar-thin">
		<p><?= esc(site_copyright()) ?> Built with <a href="https://emun.web.id/" target="_blank" rel="noopener noreferrer">Emun</a> using <?= esc(ucwords(str_replace(['-', '_'], ' ', $theme))) ?> Theme.</p>
		<p class="ml-auto">Page rendered in {elapsed_time} seconds</p>
	</div>
</footer>