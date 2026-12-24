<?php

/**
 * Site Settings helpers for themes (default and third-party).
 *
 * Asset URLs: a custom upload when available, otherwise the active theme's
 * default asset, otherwise the default theme's asset. All URLs go through
 * base_url(), so root and subdirectory installs both work.
 */

use App\Libraries\SiteAssets\SiteAssetManager;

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


if (! function_exists('site_thumbnail_resolver')) {

	/**
	 * Shared URL resolver for theme helpers. It reads only the thumbnail
	 * row and never touches storage, so rendering does no storage I/O.
	 */
	function site_thumbnail_resolver(): \App\Libraries\Thumbnails\ThumbnailUrlResolver
	{
		static $resolver = null;

		return $resolver ??= new \App\Libraries\Thumbnails\ThumbnailUrlResolver(service('storage'));
	}
}

if (! function_exists('site_thumbnail_public')) {

	/** True when a row may be shown on a public page. */
	function site_thumbnail_public(?array $thumbnail): bool
	{
		return $thumbnail !== null
			&& ($thumbnail['kind'] ?? 'thumbnail') === 'thumbnail'
			&& ($thumbnail['access'] ?? '') === 'public';
	}
}

if (! function_exists('site_thumbnail_url')) {

	/**
	 * URL of a thumbnail variant ('small', 'medium' or 'large').
	 *
	 * Returns '' when there is nothing safe to show: no thumbnail, a
	 * thumbnail that is not public, or a storage problem. A public page
	 * never fails because of its thumbnail.
	 *
	 * @param array<string, mixed>|null $thumbnail Row of kind=thumbnail
	 */
	function site_thumbnail_url(?array $thumbnail, string $variant = 'small'): string
	{
		if (! site_thumbnail_public($thumbnail)) {
			return '';
		}

		try {
			return site_thumbnail_resolver()->url($thumbnail, $variant) ?? '';
		} catch (\Throwable $e) {
			log_message('warning', 'Thumbnail URL failed: {message}', ['message' => $e->getMessage()]);

			return '';
		}
	}
}

if (! function_exists('site_thumbnail_dimension')) {

	/** Intrinsic 'width' or 'height' of a thumbnail variant, or ''. */
	function site_thumbnail_dimension(?array $thumbnail, string $dimension, string $variant = 'small'): string
	{
		if (! site_thumbnail_public($thumbnail)) {
			return '';
		}

		try {
			$value = site_thumbnail_resolver()->dimension($thumbnail, $variant, $dimension);
		} catch (\Throwable) {
			return '';
		}

		return $value !== null ? (string) $value : '';
	}
}

if (! function_exists('site_thumbnail_srcset')) {

	/** Responsive srcset with one candidate per variant width, or ''. */
	function site_thumbnail_srcset(?array $thumbnail): string
	{
		if (! site_thumbnail_public($thumbnail)) {
			return '';
		}

		try {
			return site_thumbnail_resolver()->srcset($thumbnail);
		} catch (\Throwable $e) {
			log_message('warning', 'Thumbnail srcset failed: {message}', ['message' => $e->getMessage()]);

			return '';
		}
	}
}

if (! function_exists('site_item_og')) {

	/**
	 * SEO data for a public item page.
	 *
	 * Call this only after the item passed the public visibility checks.
	 * The thumbnail is used only when it is public; otherwise the site
	 * image is used. No storage I/O.
	 *
	 * The description is the item's own, with whitespace collapsed. It is
	 * empty when the item has none, so that the page carries no
	 * description at all rather than the site's: citation tools such as
	 * Zotero read <meta name="description"> as the abstract.
	 *
	 * @param array<string, mixed>      $item
	 * @param array<string, mixed>|null $thumbnail
	 *
	 * @return array{image: string, card: string, type: string, description: string}
	 */
	function site_item_og(array $item, ?array $thumbnail): array
	{
		$description = trim((string) preg_replace('/\s+/u', ' ', (string) ($item['description'] ?? '')));
		$url         = site_thumbnail_url($thumbnail, 'large');

		if ($url !== '') {
			return ['image' => $url, 'card' => 'summary', 'type' => 'article', 'description' => $description];
		}

		return [
			'image'       => site_og_image_url(),
			'card'        => 'summary_large_image',
			'type'        => 'article',
			'description' => $description,
		];
	}
}

if (! function_exists('site_head_tags')) {

	/**
	 * Favicons, meta description, robots, Open Graph, Twitter card and
	 * citation tags.
	 *
	 * A page passes its own description in $seo['description']; an empty
	 * one prints no description at all. Without the key, the site
	 * description is used.
	 *
	 * $seo['citation'] holds the Item's citation_* tags from
	 * CitationResolver; they are printed after the social tags.
	 *
	 * @param array{title?: string, description?: string, image?: string, type?: string, card?: string, citation?: list<array{name: string, content: string}>} $seo
	 */
	function site_head_tags(array $seo = []): string
	{
		$siteTitle = trim((string) setting('Site.siteTitle'));
		$title     = trim((string) ($seo['title'] ?? '')) ?: $siteTitle;
		$desc      = array_key_exists('description', $seo)
			? trim((string) $seo['description'])
			: trim((string) setting('Site.siteDesc'));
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

		// Citation (Highwire Press) tags, from CitationResolver.
		foreach (is_array($seo['citation'] ?? null) ? $seo['citation'] : [] as $citation) {
			if (isset($citation['name'], $citation['content'])) {
				$tags[] = $meta('name', (string) $citation['name'], (string) $citation['content']);
			}
		}

		return implode("\n", $tags);
	}
}