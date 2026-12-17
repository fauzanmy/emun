<?php

declare(strict_types=1);

namespace App\Libraries\SiteAssets;

use CodeIgniter\HTTP\Files\UploadedFile;
use GdImage;
use Throwable;
use App\Libraries\Themes\ThemeManager;

/**
 * Handles upload, processing, resolving and removal of site assets:
 * logo, favicon set and Open Graph image.
 *
 * Settings store paths relative to FCPATH only, e.g. "uploads/site/logo-ab12cd34.png".
 */
class SiteAssetManager
{
	public const DIR         = 'uploads/site';
	public const FAVICON_DIR = 'uploads/site/favicon';

	public const LOGO_MAX_WIDTH  = 300;
	public const LOGO_MAX_HEIGHT = 128;
	public const OG_MAX_WIDTH    = 1200;

	private const MAX_PIXELS = 12000000;

	private const MAX_BYTES = [
		'siteLogo'    => 2 * 1024 * 1024,
		'siteFavicon' => 2 * 1024 * 1024,
		'ogImage'     => 5 * 1024 * 1024,
	];

	private const ALLOWED = [
		'siteLogo'    => ['image/jpeg', 'image/png', 'image/webp'],
		'siteFavicon' => ['image/jpeg', 'image/png', 'image/webp'],
		'ogImage'     => ['image/jpeg', 'image/png'],
	];

	private const MIME_EXT = [
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/webp' => 'webp',
	];

	private const CLIENT_EXT = [
		'image/jpeg' => ['jpg', 'jpeg'],
		'image/png'  => ['png'],
		'image/webp' => ['webp'],
	];

	/** Setting key => strict pattern of a valid managed path. */
	private const PATTERNS = [
		'siteLogo'    => '#^uploads/site/logo-[a-f0-9]{8}\.(?:png|jpg|webp)$#',
		'ogImage'     => '#^uploads/site/og-[a-f0-9]{8}\.(?:png|jpg)$#',
		'siteFavicon' => '#^uploads/site/favicon/source-[a-f0-9]{8}\.png$#',
	];

	/** Setting key => default file inside the theme's public directory. */
	private const THEME_DEFAULTS = [
		'siteLogo' => ['images/logo.webp', 'images/logo.png'],
		'ogImage'  => ['images/og-default.png'],
	];

	/** Generated favicon files (besides favicon.ico) => size in px. */
	private const FAVICON_FILES = [
		'favicon-16x16.png'          => 16,
		'favicon-32x32.png'          => 32,
		'apple-touch-icon.png'       => 180,
		'android-chrome-192x192.png' => 192,
		'android-chrome-512x512.png' => 512,
	];

	/** Public (document root) directory, with a trailing separator. */
	private string $root;

	/**
	 * @param string|null $publicPath Document root; defaults to FCPATH.
	 *                                Overridable so tests never touch public/.
	 */
	public function __construct(?string $publicPath = null)
	{
		$this->root = rtrim($publicPath ?? FCPATH, '/\\') . DIRECTORY_SEPARATOR;
	}

	// ------------------------------------------------------------------
	// Resolving
	// ------------------------------------------------------------------

	/**
	 * True when the setting holds a valid managed path and the file exists.
	 */
	public function hasCustom(string $key): bool
	{
		if (! isset(self::PATTERNS[$key])) {
			return false;
		}

		$path = (string) setting('Site.' . $key);

		return preg_match(self::PATTERNS[$key], $path) === 1
			&& is_file($this->root . $path);
	}

	/**
	 * URL for siteLogo or ogImage: custom upload, otherwise theme default.
	 */
	public function url(string $key): string
	{
		if ($this->hasCustom($key)) {
			$path = (string) setting('Site.' . $key);

			return base_url($path) . '?v=' . filemtime($this->root . $path);
		}

		return $this->themeAssetUrl(self::THEME_DEFAULTS[$key] ?? []);
	}

	/**
	 * Favicon files as [file name => URL].
	 * Custom set when available, otherwise the theme's favicon.png.
	 *
	 * @return array<string, string>
	 */
	public function faviconUrls(): array
	{
		if ($this->hasCustom('siteFavicon')) {
			$urls  = [];
			$names = array_merge(
				['favicon.ico', 'site.webmanifest'],
				array_keys(self::FAVICON_FILES)
			);

			foreach ($names as $name) {
				$abs = $this->root . self::FAVICON_DIR . '/' . $name;

				if (is_file($abs)) {
					$urls[$name] = base_url(self::FAVICON_DIR . '/' . $name) . '?v=' . filemtime($abs);
				}
			}

			if ($urls !== []) {
				return $urls;
			}
		}

		return ['favicon.png' => $this->themeAssetUrl(['images/favicon.png'])];
	}

	/**
	 * Active theme first, then the default theme.
	 */
	/**
	 * @param list<string> $candidates Files inside the theme's public directory,
	 *                                 in order of preference.
	 */
	private function themeAssetUrl(array $candidates): string
	{
		$active = (new ThemeManager())->getActiveTheme();

		foreach (array_unique([$active, 'default']) as $slug) {
			foreach ($candidates as $file) {
				if (is_file($this->root . 'themes/' . $slug . '/' . $file)) {
					return base_url('themes/' . $slug . '/' . $file);
				}
			}
		}

		return base_url('themes/default/' . ($candidates[0] ?? ''));
	}

	// ------------------------------------------------------------------
	// Store
	// ------------------------------------------------------------------

	/**
	 * Resize to fit 300x128 (contain, never upscale, never crop).
	 *
	 * @return string Relative path to store in settings.
	 */
	public function storeLogo(UploadedFile $file): string
	{
		[$w, $h, $mime, $tmp] = $this->inspect($file, 'siteLogo');

		$src   = $this->load($tmp);
		$ratio = min(1.0, self::LOGO_MAX_WIDTH / $w, self::LOGO_MAX_HEIGHT / $h);
		$nw    = max(1, (int) round($w * $ratio));
		$nh    = max(1, (int) round($h * $ratio));

		$out = $this->scaled($src, $nw, $nh, $mime === 'image/jpeg');

		return $this->write($out, $mime, 'logo');
	}

	/**
	 * Validate dimensions and ratio, downscale to max 1200px width.
	 *
	 * @return string Relative path to store in settings.
	 */
	public function storeOgImage(UploadedFile $file): string
	{
		[$w, $h, $mime, $tmp] = $this->inspect($file, 'ogImage');

		if ($w < 600 || $h < 315) {
			throw new SiteAssetException('OG image must be at least 600 × 315 px (recommended 1200 × 630 px).');
		}

		$ratio = $w / $h;

		if ($ratio < 1.72 || $ratio > 2.10) {
			throw new SiteAssetException('OG image aspect ratio must be about 1.91:1 (recommended 1200 × 630 px).');
		}

		$src = $this->load($tmp);
		$nw  = min($w, self::OG_MAX_WIDTH);
		$nh  = max(1, (int) round($h * $nw / $w));

		$out = $this->scaled($src, $nw, $nh, $mime === 'image/jpeg');

		return $this->write($out, $mime, 'og');
	}

	/**
	 * Generate the whole favicon set from one source image.
	 * Built in a temp directory, then swapped in.
	 *
	 * @return string Relative path of the stored source file.
	 */
	public function storeFavicon(UploadedFile $file): string
	{
		[$w, $h, , $tmp] = $this->inspect($file, 'siteFavicon');

		if (min($w, $h) < 192) {
			throw new SiteAssetException('Favicon source must be at least 192 × 192 px (recommended 512 × 512 px, square).');
		}

		$src = $this->load($tmp);

		$root = $this->root . self::DIR;
		$this->ensureDir($root);

		$temp       = $root . '/favicon.tmp-' . bin2hex(random_bytes(4));
		$final      = $this->root . self::FAVICON_DIR;
		$sourceName = 'source-' . bin2hex(random_bytes(4)) . '.png';

		try {
			if (! mkdir($temp, 0755, true) && ! is_dir($temp)) {
				throw new SiteAssetException('Favicon directory could not be created.');
			}

			// Source copy (kept for regeneration), capped at 1024px.
			$ratio     = min(1.0, 1024 / max($w, $h));
			$sourceImg = $this->scaled(
				$src,
				max(1, (int) round($w * $ratio)),
				max(1, (int) round($h * $ratio)),
				false
			);

			if (! imagepng($sourceImg, $temp . '/' . $sourceName, 9)) {
				throw new SiteAssetException('Favicon source could not be saved.');
			}

			// PNG sizes. apple-touch-icon gets a white background (iOS ignores alpha).
			foreach (self::FAVICON_FILES as $name => $size) {
				$png = $this->pngBinary($this->padded($src, $size, $name === 'apple-touch-icon.png'));
				$this->put($temp . '/' . $name, $png);
			}

			// favicon.ico (16, 32, 48 — PNG-compressed entries).
			$icoPngs = [];

			foreach ([16, 32, 48] as $size) {
				$icoPngs[$size] = $this->pngBinary($this->padded($src, $size, false));
			}

			$this->put($temp . '/favicon.ico', $this->buildIco($icoPngs));

			// Manifest so android-chrome icons are actually usable.
			$manifest = json_encode([
				'icons' => [
					['src' => 'android-chrome-192x192.png', 'sizes' => '192x192', 'type' => 'image/png'],
					['src' => 'android-chrome-512x512.png', 'sizes' => '512x512', 'type' => 'image/png'],
				],
			], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
			$this->put($temp . '/site.webmanifest', (string) $manifest);

			// Swap with backup so a failed rename cannot lose the old set.
			$backup = null;

			if (is_dir($final)) {
				$backup = $final . '.old-' . bin2hex(random_bytes(4));

				if (! rename($final, $backup)) {
					throw new SiteAssetException('Favicon could not be replaced.');
				}
			}

			if (! rename($temp, $final)) {
				if ($backup !== null) {
					rename($backup, $final);
				}

				throw new SiteAssetException('Favicon could not be replaced.');
			}

			if ($backup !== null) {
				$this->deleteDir($backup);
			}
		} catch (Throwable $e) {
			$this->deleteDir($temp);

			throw $e instanceof SiteAssetException
				? $e
				: new SiteAssetException('Favicon could not be generated.', 0, $e);
		}

		return self::FAVICON_DIR . '/' . $sourceName;
	}

	// ------------------------------------------------------------------
	// Remove
	// ------------------------------------------------------------------

	/**
	 * Remove the physical file(s) of an asset. Only paths matching the strict
	 * pattern are ever deleted.
	 */
	public function remove(string $key, string $path): void
	{
		if ($key === 'siteFavicon') {
			$this->deleteDir($this->root . self::FAVICON_DIR);

			return;
		}

		if (isset(self::PATTERNS[$key]) && preg_match(self::PATTERNS[$key], $path) === 1) {
			@unlink($this->root . $path);
		}
	}

	// ------------------------------------------------------------------
	// Internals
	// ------------------------------------------------------------------

	/**
	 * Validate an upload by actual content, not only by extension.
	 *
	 * @return array{0:int,1:int,2:string,3:string} width, height, mime, temp path
	 */
	private function inspect(UploadedFile $file, string $key): array
	{
		$this->requireGd();

		if (! $file->isValid()) {
			throw new SiteAssetException($file->getErrorString());
		}

		$name = $file->getClientName();

		if ($name === '' || strlen($name) > 255 || preg_match('/[\x00-\x1F\x7F\/\\\\]/', $name) === 1) {
			throw new SiteAssetException('Invalid file name.');
		}

		if ($file->getSize() > self::MAX_BYTES[$key]) {
			throw new SiteAssetException(sprintf(
				'File is too large (maximum %d MB).',
				self::MAX_BYTES[$key] / 1024 / 1024
			));
		}

		$tmp  = $file->getTempName();
		$info = @getimagesize($tmp);

		if ($info === false) {
			throw new SiteAssetException('The file is not a valid image.');
		}

		$mime = $info['mime'];

		if (! in_array($mime, self::ALLOWED[$key], true)) {
			throw new SiteAssetException('Unsupported image format. Allowed: '
				. implode(', ', array_map(static fn (string $m): string => strtoupper(self::MIME_EXT[$m]), self::ALLOWED[$key])) . '.');
		}

		if ($mime === 'image/webp' && ! function_exists('imagewebp')) {
			throw new SiteAssetException('This server does not support WebP images.');
		}

		if (! in_array(strtolower($file->getClientExtension()), self::CLIENT_EXT[$mime], true)) {
			throw new SiteAssetException('The file extension does not match the image content.');
		}

		if ((new \finfo(FILEINFO_MIME_TYPE))->file($tmp) !== $mime) {
			throw new SiteAssetException('The file content type could not be verified.');
		}

		if ($info[0] * $info[1] > self::MAX_PIXELS) {
			throw new SiteAssetException('Image dimensions are too large.');
		}

		return [(int) $info[0], (int) $info[1], $mime, $tmp];
	}

	/**
	 * Fail with a readable message instead of a fatal error when GD is missing.
	 */
	private function requireGd(): void
	{
		if (! extension_loaded('gd') || ! function_exists('imagecreatefromstring')) {
			throw new SiteAssetException('Image processing requires the PHP GD extension.');
		}
	}

	private function load(string $tmp): GdImage
	{
		$data = file_get_contents($tmp);
		$img  = $data === false ? false : @imagecreatefromstring($data);

		if (! $img instanceof GdImage) {
			throw new SiteAssetException('The image could not be processed.');
		}

		return $img;
	}

	private function canvas(int $w, int $h, bool $opaque): GdImage
	{
		$img = imagecreatetruecolor($w, $h);

		if ($opaque) {
			imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
			imagealphablending($img, true);
		} else {
			imagealphablending($img, false);
			imagesavealpha($img, true);
			imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
		}

		return $img;
	}

	/**
	 * Resample the whole image to exactly $w x $h.
	 */
	private function scaled(GdImage $src, int $w, int $h, bool $opaque): GdImage
	{
		$dst = $this->canvas($w, $h, $opaque);

		imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, imagesx($src), imagesy($src));

		return $dst;
	}

	/**
	 * Fit the image inside a square canvas (contain), centered, padded.
	 */
	private function padded(GdImage $src, int $size, bool $opaque): GdImage
	{
		$sw    = imagesx($src);
		$sh    = imagesy($src);
		$ratio = $size / max($sw, $sh);
		$nw    = max(1, (int) round($sw * $ratio));
		$nh    = max(1, (int) round($sh * $ratio));

		$dst = $this->canvas($size, $size, $opaque);

		imagecopyresampled(
			$dst,
			$src,
			intdiv($size - $nw, 2),
			intdiv($size - $nh, 2),
			0,
			0,
			$nw,
			$nh,
			$sw,
			$sh
		);

		return $dst;
	}

	private function pngBinary(GdImage $img): string
	{
		ob_start();
		imagepng($img, null, 9);

		return (string) ob_get_clean();
	}

	/**
	 * Build an .ico file from PNG binaries keyed by size (max 255 px).
	 *
	 * @param array<int, string> $pngs
	 */
	private function buildIco(array $pngs): string
	{
		$header  = pack('vvv', 0, 1, count($pngs));
		$entries = '';
		$data    = '';
		$offset  = 6 + 16 * count($pngs);

		foreach ($pngs as $size => $bin) {
			$entries .= pack('CCCCvvVV', $size, $size, 0, 0, 1, 32, strlen($bin), $offset);
			$data    .= $bin;
			$offset  += strlen($bin);
		}

		return $header . $entries . $data;
	}

	/**
	 * Re-encode with GD (strips metadata and any embedded payload) and save
	 * under a random name.
	 */
	private function write(GdImage $img, string $mime, string $prefix): string
	{
		$this->ensureDir($this->root . self::DIR);

		$rel = sprintf('%s/%s-%s.%s', self::DIR, $prefix, bin2hex(random_bytes(4)), self::MIME_EXT[$mime]);
		$abs = $this->root . $rel;

		$ok = match ($mime) {
			'image/png'  => imagepng($img, $abs, 9),
			'image/webp' => imagewebp($img, $abs, 90),
			default      => imagejpeg($img, $abs, 90),
		};

		if (! $ok) {
			@unlink($abs);

			throw new SiteAssetException('The image could not be saved.');
		}

		@chmod($abs, 0644);

		return $rel;
	}

	private function put(string $path, string $contents): void
	{
		if (file_put_contents($path, $contents) === false) {
			throw new SiteAssetException('A generated file could not be saved.');
		}
	}

	private function ensureDir(string $dir): void
	{
		if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
			throw new SiteAssetException('Upload directory could not be created.');
		}
	}

	private function deleteDir(string $dir): void
	{
		if (! is_dir($dir)) {
			return;
		}

		foreach (scandir($dir) ?: [] as $item) {
			if ($item === '.' || $item === '..') {
				continue;
			}

			$path = $dir . DIRECTORY_SEPARATOR . $item;

			if (is_dir($path) && ! is_link($path)) {
				$this->deleteDir($path);
			} else {
				@unlink($path);
			}
		}

		@rmdir($dir);
	}
}