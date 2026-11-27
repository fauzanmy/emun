<?php

/**
 * Site Settings helpers for themes (default and third-party).
 *
 * Asset URLs: a custom upload when available, otherwise the active theme's
 * default asset, otherwise the default theme's asset. All URLs go through
 * base_url(), so root and subdirectory installs both work.
 */

use App\Libraries\SiteAssetManager;

if (! function_exists('site_assets')) {

	function site_assets(): SiteAssetManager
	{
		static $manager = null;

		return $manager ??= new SiteAssetManager();
	}
}

if (! function_exists('site_logo_url')) {

	/**
	 * Logo URL: custom upload, otherwise the theme's default logo.
	 */
	function site_logo_url(): string
	{
		return site_assets()->url('siteLogo');
	}
}

if (! function_exists('site_has_custom_logo')) {

	function site_has_custom_logo(): bool
	{
		return site_assets()->hasCustom('siteLogo');
	}
}

if (! function_exists('site_og_image_url')) {

	/**
	 * Site-level Open Graph image: custom upload, otherwise og-default.png.
	 */
	function site_og_image_url(): string
	{
		return site_assets()->url('ogImage');
	}
}

if (! function_exists('site_copyright')) {

	/**
	 * Plain text, escape it in the view.
	 */
	function site_copyright(): string
	{
		$text = trim((string) setting('Site.copyrightText'));

		return $text !== ''
			? $text
			: '© ' . date('Y') . ' ' . trim((string) setting('Site.siteTitle'));
	}
}

if (! function_exists('site_footer_info')) {

	/**
	 * Plain text, escape it in the view.
	 */
	function site_footer_info(): string
	{
		return trim((string) setting('Site.footerInfo'));
	}
}

if (! function_exists('site_social_links')) {

	/**
	 * Configured social links. Values are re-validated on output: https only.
	 *
	 * @return list<array{key: string, label: string, url: string}>
	 */
	function site_social_links(): array
	{
		$labels = [
			'socialFacebook'  => 'Facebook',
			'socialInstagram' => 'Instagram',
			'socialTwitter'   => 'X / Twitter',
			'socialYoutube'   => 'YouTube',
			'socialLinkedin'  => 'LinkedIn',
			'socialThreads'   => 'Threads',
			'socialTiktok'    => 'TikTok',
			'socialWhatsApp'  => 'WhatsApp',
			'socialTelegram'  => 'Telegram',
		];

		$links = [];

		foreach ($labels as $key => $label) {
			$url = trim((string) setting('Site.' . $key));

			if (
				$url === ''
				|| preg_match('#^https://#i', $url) !== 1
				|| filter_var($url, FILTER_VALIDATE_URL) === false
			) {
				continue;
			}

			$links[] = ['key' => $key, 'label' => $label, 'url' => $url];
		}

		return $links;
	}
}

if (! function_exists('site_tracking_code')) {

	/**
	 * Tracking snippet, to be printed RAW inside <head>.
	 *
	 * The snippet is trusted input (only users with settings.analytics can set
	 * it), but anything that could break the page structure is refused.
	 */
	function site_tracking_code(): string
	{
		$code = trim((string) setting('Site.trackingCode'));

		if ($code === '') {
			return '';
		}

		if (preg_match('~<\?|</?(?:html|head|body)\b~i', $code) === 1) {
			log_message('warning', 'Tracking code skipped: it contains structural HTML or PHP tags.');

			return '';
		}

		return $code;
	}
}

if (! function_exists('site_item_og')) {

	/**
	 * SEO data for a public item page.
	 *
	 * Call this only after the item passed the public visibility checks.
	 * Priority: item OG rendition (not implemented yet) -> item thumbnail
	 * -> Site OG image -> theme default.
	 *
	 * @param array<string, mixed>      $item
	 * @param array<string, mixed>|null $thumbnail
	 *
	 * @return array{image: string, card: string, type: string}
	 */
	function site_item_og(array $item, ?array $thumbnail, ?string $publicPath = null): array
	{
		if ($thumbnail !== null && ! empty($thumbnail['stored_name'])) {
			$relative = 'uploads/thumbnails/item-'
				. (int) $item['id'] . '-'
				. basename((string) $thumbnail['stored_name']);

			// Only a file that is really public is ever exposed.
			if (is_file(rtrim($publicPath ?? FCPATH, '/\\') . DIRECTORY_SEPARATOR . $relative)) {
				return ['image' => base_url($relative), 'card' => 'summary', 'type' => 'article'];
			}
		}

		return ['image' => site_og_image_url(), 'card' => 'summary_large_image', 'type' => 'article'];
	}
}

if (! function_exists('site_head_tags')) {

	/**
	 * Favicons, meta description, robots, Open Graph and Twitter card tags.
	 *
	 * @param array{title?: string, image?: string, type?: string, card?: string} $seo
	 */
	function site_head_tags(array $seo = []): string
	{
		$siteTitle = trim((string) setting('Site.siteTitle'));
		$title     = trim((string) ($seo['title'] ?? '')) ?: $siteTitle;
		$desc      = trim((string) setting('Site.siteDesc'));
		$image     = trim((string) ($seo['image'] ?? '')) ?: site_og_image_url();

		$type = (string) ($seo['type'] ?? 'website');
		$type = in_array($type, ['website', 'article'], true) ? $type : 'website';

		$card = (string) ($seo['card'] ?? 'summary_large_image');
		$card = in_array($card, ['summary', 'summary_large_image'], true) ? $card : 'summary_large_image';

		$meta = static fn (string $attr, string $name, string $value): string => sprintf(
			'<meta %s="%s" content="%s">',
			$attr,
			esc($name),
			esc($value)
		);

		$tags = [];

		// Favicons.
		$icons = site_assets()->faviconUrls();

		if (isset($icons['favicon.ico'])) {
			$tags[] = '<link rel="icon" type="image/x-icon" href="' . esc($icons['favicon.ico']) . '">';
			$tags[] = '<link rel="icon" type="image/png" sizes="32x32" href="' . esc($icons['favicon-32x32.png'] ?? '') . '">';
			$tags[] = '<link rel="icon" type="image/png" sizes="16x16" href="' . esc($icons['favicon-16x16.png'] ?? '') . '">';
			$tags[] = '<link rel="apple-touch-icon" sizes="180x180" href="' . esc($icons['apple-touch-icon.png'] ?? '') . '">';

			if (isset($icons['site.webmanifest'])) {
				$tags[] = '<link rel="manifest" href="' . esc($icons['site.webmanifest']) . '">';
			}
		} else {
			$tags[] = '<link rel="icon" type="image/png" href="' . esc((string) reset($icons)) . '">';
		}

		// Description and indexing.
		if ($desc !== '') {
			$tags[] = $meta('name', 'description', $desc);
		}

		if (! (bool) setting('Site.allowIndexing')) {
			$tags[] = $meta('name', 'robots', 'noindex, nofollow');
		}

		// Open Graph.
		$tags[] = $meta('property', 'og:site_name', $siteTitle);
		$tags[] = $meta('property', 'og:title', $title);
		$tags[] = $meta('property', 'og:type', $type);
		$tags[] = $meta('property', 'og:url', (string) current_url());
		$tags[] = $meta('property', 'og:image', $image);

		if ($desc !== '') {
			$tags[] = $meta('property', 'og:description', $desc);
		}

		// Twitter / X card.
		$tags[] = $meta('name', 'twitter:card', $card);

		return implode("\n", $tags);
	}
}