<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\SiteAssets;

use App\Libraries\SiteAssets\SiteAssetException;
use App\Libraries\SiteAssets\SiteAssetManager;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Runs against a temporary document root, never against public/.
 *
 * @internal
 */
final class SiteAssetManagerTest extends CIUnitTestCase
{
	private string $base;
	private string $root;
	private string $src;
	private SiteAssetManager $manager;

	protected function setUp(): void
	{
		parent::setUp();

		$this->base = sys_get_temp_dir() . '/emun-site-' . bin2hex(random_bytes(4));
		$this->root = $this->base . '/public';
		$this->src  = $this->base . '/src';

		mkdir($this->root, 0775, true);
		mkdir($this->src, 0775, true);

		$this->manager = new SiteAssetManager($this->root);
	}

	protected function tearDown(): void
	{
		$this->removeDirectory($this->base);
		setting()->flush();

		parent::tearDown();
	}

	// ------------------------------------------------------------------
	// Logo
	// ------------------------------------------------------------------

	/**
	 * @return array<string, array{0:int, 1:int, 2:int, 3:int}>
	 */
	public static function logoSizes(): array
	{
		// source w, source h, expected w, expected h
		return [
			'horizontal'            => [1000, 200, 300, 60],
			'square'                => [400, 400, 128, 128],
			'vertical'              => [200, 1000, 26, 128],
			'small is not upscaled' => [100, 50, 100, 50],
			'exactly at the limit'  => [300, 128, 300, 128],
		];
	}

	#[DataProvider('logoSizes')]
	public function testLogoIsResizedToFitWithoutCropOrDistortion(int $sw, int $sh, int $ew, int $eh): void
	{
		$rel = $this->manager->storeLogo($this->upload($this->makeImage('png', $sw, $sh)));

		$this->assertMatchesRegularExpression('#^uploads/site/logo-[a-f0-9]{8}\.png$#', $rel);

		[$w, $h] = $this->dimensions($rel);

		$this->assertSame([$ew, $eh], [$w, $h]);
		$this->assertLessThanOrEqual(300, $w);
		$this->assertLessThanOrEqual(128, $h);

		// Aspect ratio is preserved (rounding tolerance only).
		$this->assertEqualsWithDelta($sw / $sh, $w / $h, ($sw / $sh) * 0.03);
	}

	/**
	 * @return array<string, array{0:string}>
	 */
	public static function logoFormats(): array
	{
		return ['jpeg' => ['jpg'], 'webp' => ['webp']];
	}

	#[DataProvider('logoFormats')]
	public function testLogoKeepsTheUploadedFormat(string $ext): void
	{
		$rel = $this->manager->storeLogo($this->upload($this->makeImage($ext, 600, 200)));

		$this->assertStringEndsWith('.' . $ext, $rel);
		$this->assertFileExists($this->root . '/' . $rel);
	}

	public function testStoredPathIsRelativeNeverAbsolute(): void
	{
		$rel = $this->manager->storeLogo($this->upload($this->makeImage('png', 200, 100)));

		$this->assertStringStartsNotWith('/', $rel);
		$this->assertStringNotContainsString($this->root, $rel);
		$this->assertStringNotContainsString('..', $rel);
	}

	public function testLogoRejectsUnsupportedFormat(): void
	{
		$this->expectException(SiteAssetException::class);
		$this->expectExceptionMessage('Unsupported image format');

		$this->manager->storeLogo($this->upload($this->makeImage('gif', 100, 100)));
	}

	public function testLogoRejectsFileThatIsNotAnImage(): void
	{
		$path = $this->src . '/fake.png';
		file_put_contents($path, '<?php echo "not an image";');

		$this->expectException(SiteAssetException::class);
		$this->expectExceptionMessage('not a valid image');

		$this->manager->storeLogo($this->upload($path));
	}

	public function testLogoRejectsExtensionThatDoesNotMatchContent(): void
	{
		$path = $this->makeImage('png', 100, 100);

		$this->expectException(SiteAssetException::class);
		$this->expectExceptionMessage('extension does not match');

		$this->manager->storeLogo($this->upload($path, 'logo.jpg'));
	}

	public function testLogoRejectsOversizedFile(): void
	{
		$path = $this->makeImage('png', 100, 100);

		$this->expectException(SiteAssetException::class);
		$this->expectExceptionMessage('too large');

		$this->manager->storeLogo($this->upload($path, null, 3 * 1024 * 1024));
	}

	public function testLogoRejectsDangerousFileName(): void
	{
		$path = $this->makeImage('png', 100, 100);

		$this->expectException(SiteAssetException::class);
		$this->expectExceptionMessage('Invalid file name');

		$this->manager->storeLogo($this->upload($path, '../evil.png'));
	}

	// ------------------------------------------------------------------
	// Open Graph image
	// ------------------------------------------------------------------

	/**
	 * @return array<string, array{0:int, 1:int, 2:int, 3:int}>
	 */
	public static function ogSizes(): array
	{
		return [
			'recommended size stays as is' => [1200, 630, 1200, 630],
			'minimum size is accepted'     => [600, 315, 600, 315],
			'larger image is downscaled'   => [2400, 1260, 1200, 630],
		];
	}

	#[DataProvider('ogSizes')]
	public function testOgImageSizes(int $sw, int $sh, int $ew, int $eh): void
	{
		$rel = $this->manager->storeOgImage($this->upload($this->makeImage('png', $sw, $sh)));

		$this->assertMatchesRegularExpression('#^uploads/site/og-[a-f0-9]{8}\.png$#', $rel);
		$this->assertSame([$ew, $eh], $this->dimensions($rel));
	}

	public function testOgImageRejectsWrongAspectRatio(): void
	{
		$this->expectException(SiteAssetException::class);
		$this->expectExceptionMessage('aspect ratio');

		$this->manager->storeOgImage($this->upload($this->makeImage('png', 1000, 1000)));
	}

	public function testOgImageRejectsTooSmallImage(): void
	{
		$this->expectException(SiteAssetException::class);
		$this->expectExceptionMessage('at least 600');

		$this->manager->storeOgImage($this->upload($this->makeImage('png', 500, 262)));
	}

	public function testOgImageRejectsWebp(): void
	{
		$this->expectException(SiteAssetException::class);
		$this->expectExceptionMessage('Unsupported image format');

		$this->manager->storeOgImage($this->upload($this->makeImage('webp', 1200, 630)));
	}

	// ------------------------------------------------------------------
	// Favicon
	// ------------------------------------------------------------------

	public function testFaviconGeneratesTheWholeSet(): void
	{
		$rel = $this->manager->storeFavicon($this->upload($this->makeImage('png', 512, 512)));

		$this->assertMatchesRegularExpression('#^uploads/site/favicon/source-[a-f0-9]{8}\.png$#', $rel);

		$dir = $this->root . '/uploads/site/favicon';

		$sizes = [
			'favicon-16x16.png'          => 16,
			'favicon-32x32.png'          => 32,
			'apple-touch-icon.png'       => 180,
			'android-chrome-192x192.png' => 192,
			'android-chrome-512x512.png' => 512,
		];

		foreach ($sizes as $name => $size) {
			$this->assertFileExists($dir . '/' . $name);
			$this->assertSame([$size, $size], $this->dimensions('uploads/site/favicon/' . $name), $name);
		}

		$this->assertFileExists($this->root . '/' . $rel);
		$this->assertFileExists($dir . '/favicon.ico');
		$this->assertFileExists($dir . '/site.webmanifest');
	}

	public function testFaviconIcoContainsSizes16And32And48(): void
	{
		$this->manager->storeFavicon($this->upload($this->makeImage('png', 512, 512)));

		$ico  = (string) file_get_contents($this->root . '/uploads/site/favicon/favicon.ico');
		$head = unpack('vreserved/vtype/vcount', substr($ico, 0, 6));

		$this->assertSame([0, 1, 3], [$head['reserved'], $head['type'], $head['count']]);

		$widths = [];

		for ($i = 0; $i < 3; $i++) {
			$entry = unpack(
				'Cwidth/Cheight/Ccolors/Creserved/vplanes/vbits/Vsize/Voffset',
				substr($ico, 6 + 16 * $i, 16)
			);

			$png = substr($ico, $entry['offset'], $entry['size']);

			$this->assertSame("\x89PNG", substr($png, 0, 4));

			$info = getimagesizefromstring($png);
			$this->assertSame([$entry['width'], $entry['width']], [$info[0], $info[1]]);

			$widths[] = $entry['width'];
		}

		$this->assertSame([16, 32, 48], $widths);
	}

	public function testFaviconNonSquareSourceIsPaddedNotCropped(): void
	{
		$this->manager->storeFavicon($this->upload($this->makeImage('png', 600, 300)));

		$dir = $this->root . '/uploads/site/favicon';

		// 32px icon: 32x16 content centered, padding on top and bottom, transparent.
		$icon = imagecreatefrompng($dir . '/favicon-32x32.png');

		$this->assertSame(127, (imagecolorat($icon, 0, 0) >> 24) & 0x7F, 'corner is transparent padding');
		$this->assertSame(127, (imagecolorat($icon, 16, 4) >> 24) & 0x7F, 'top padding is transparent');
		$this->assertSame(0, (imagecolorat($icon, 16, 16) >> 24) & 0x7F, 'content is opaque');

		// Apple touch icon: iOS ignores alpha, so the padding is white.
		$apple = imagecreatefrompng($dir . '/apple-touch-icon.png');
		$pixel = imagecolorat($apple, 0, 0);

		$this->assertSame(0, ($pixel >> 24) & 0x7F);
		$this->assertSame(0xFFFFFF, $pixel & 0xFFFFFF);
	}

	public function testFaviconManifestListsTheAndroidIcons(): void
	{
		$this->manager->storeFavicon($this->upload($this->makeImage('png', 512, 512)));

		$manifest = json_decode(
			(string) file_get_contents($this->root . '/uploads/site/favicon/site.webmanifest'),
			true
		);

		$this->assertSame(
			['android-chrome-192x192.png', 'android-chrome-512x512.png'],
			array_column($manifest['icons'], 'src')
		);
	}

	public function testFaviconRejectsSmallSource(): void
	{
		$this->expectException(SiteAssetException::class);
		$this->expectExceptionMessage('at least 192');

		$this->manager->storeFavicon($this->upload($this->makeImage('png', 100, 100)));
	}

	public function testFaviconReplacementLeavesExactlyOneSet(): void
	{
		$first  = $this->manager->storeFavicon($this->upload($this->makeImage('png', 512, 512)));
		$second = $this->manager->storeFavicon($this->upload($this->makeImage('png', 400, 400)));

		$this->assertNotSame($first, $second);
		$this->assertFileDoesNotExist($this->root . '/' . $first);
		$this->assertCount(1, glob($this->root . '/uploads/site/favicon/source-*.png') ?: []);

		// No temp or backup directories are left behind.
		$this->assertSame([], glob($this->root . '/uploads/site/favicon.*') ?: []);
	}

	public function testFailedFaviconUploadKeepsTheExistingSet(): void
	{
		$rel = $this->manager->storeFavicon($this->upload($this->makeImage('png', 512, 512)));

		try {
			$this->manager->storeFavicon($this->upload($this->makeImage('png', 100, 100)));
			$this->fail('Expected SiteAssetException.');
		} catch (SiteAssetException) {
			// Expected.
		}

		$this->assertFileExists($this->root . '/' . $rel);
		$this->assertFileExists($this->root . '/uploads/site/favicon/favicon.ico');
	}

	// ------------------------------------------------------------------
	// Remove
	// ------------------------------------------------------------------

	public function testRemoveDeletesOnlyManagedFiles(): void
	{
		$rel = $this->manager->storeLogo($this->upload($this->makeImage('png', 200, 100)));

		$sentinel = $this->base . '/sentinel.txt';
		file_put_contents($sentinel, 'keep me');

		$this->manager->remove('siteLogo', '../sentinel.txt');
		$this->manager->remove('siteLogo', 'uploads/site/../../sentinel.txt');
		$this->manager->remove('siteLogo', '/etc/passwd');

		$this->assertFileExists($sentinel);

		$this->manager->remove('siteLogo', $rel);

		$this->assertFileDoesNotExist($this->root . '/' . $rel);
	}

	public function testRemovingTheFaviconDeletesTheWholeSet(): void
	{
		$rel = $this->manager->storeFavicon($this->upload($this->makeImage('png', 512, 512)));

		$this->manager->remove('siteFavicon', $rel);

		$this->assertDirectoryDoesNotExist($this->root . '/uploads/site/favicon');
	}

	// ------------------------------------------------------------------
	// Resolving
	// ------------------------------------------------------------------

	public function testWithoutCustomAssetTheThemeDefaultIsUsed(): void
	{
		$this->themeFile('default', 'images/logo.png');

		$this->assertFalse($this->manager->hasCustom('siteLogo'));
		$this->assertSame(
			base_url('themes/default/images/logo.png'),
			$this->manager->url('siteLogo')
		);
	}

	public function testLogoWebpIsPreferredOverPngInTheTheme(): void
	{
		$this->themeFile('default', 'images/logo.png');
		$this->themeFile('default', 'images/logo.webp');

		$this->assertSame(
			base_url('themes/default/images/logo.webp'),
			$this->manager->url('siteLogo')
		);
	}

	public function testActiveThemeIsPreferredAndFallsBackToDefaultTheme(): void
	{
		setting()->set('Emun.theme', 'custom');

		$this->themeFile('default', 'images/og-default.png');

		// The third-party theme ships no OG image: default theme is used.
		$this->assertSame(
			base_url('themes/default/images/og-default.png'),
			$this->manager->url('ogImage')
		);

		$this->themeFile('custom', 'images/og-default.png');

		$this->assertSame(
			base_url('themes/custom/images/og-default.png'),
			$this->manager->url('ogImage')
		);
	}

	public function testCustomAssetWinsAndIsVersioned(): void
	{
		$rel = $this->manager->storeLogo($this->upload($this->makeImage('png', 200, 100)));
		setting()->set('Site.siteLogo', $rel);

		$this->assertTrue($this->manager->hasCustom('siteLogo'));

		$url = $this->manager->url('siteLogo');

		$this->assertStringStartsWith(base_url($rel) . '?v=', $url);
	}

	/**
	 * @return array<string, array{0:string}>
	 */
	public static function invalidStoredValues(): array
	{
		return [
			'legacy absolute URL'      => ['https://example.com/logo.png'],
			'legacy root-relative'     => ['/dashboard/images/logo.png'],
			'path traversal'           => ['uploads/site/../../index.php'],
			'wrong folder'             => ['uploads/other/logo-abcdef12.png'],
			'valid pattern, no file'   => ['uploads/site/logo-abcdef12.png'],
			'empty'                    => [''],
		];
	}

	#[DataProvider('invalidStoredValues')]
	public function testInvalidStoredValuesFallBackToTheThemeDefault(string $stored): void
	{
		$this->themeFile('default', 'images/logo.png');
		setting()->set('Site.siteLogo', $stored);

		$this->assertFalse($this->manager->hasCustom('siteLogo'));
		$this->assertSame(
			base_url('themes/default/images/logo.png'),
			$this->manager->url('siteLogo')
		);
	}

	public function testFaviconUrlsFallBackToTheThemeFavicon(): void
	{
		$this->assertSame(['favicon.png'], array_keys($this->manager->faviconUrls()));
	}

	public function testFaviconUrlsListTheGeneratedSet(): void
	{
		$rel = $this->manager->storeFavicon($this->upload($this->makeImage('png', 512, 512)));
		setting()->set('Site.siteFavicon', $rel);

		$urls = $this->manager->faviconUrls();

		$this->assertEqualsCanonicalizing(
			[
				'favicon.ico',
				'site.webmanifest',
				'favicon-16x16.png',
				'favicon-32x32.png',
				'apple-touch-icon.png',
				'android-chrome-192x192.png',
				'android-chrome-512x512.png',
			],
			array_keys($urls)
		);

		foreach ($urls as $url) {
			$this->assertStringContainsString('/uploads/site/favicon/', $url);
			$this->assertStringContainsString('?v=', $url);
		}
	}

	// ------------------------------------------------------------------
	// Helpers
	// ------------------------------------------------------------------

	private function makeImage(string $ext, int $w, int $h): string
	{
		$img = imagecreatetruecolor($w, $h);
		imagealphablending($img, false);
		imagesavealpha($img, true);
		imagefill($img, 0, 0, imagecolorallocatealpha($img, 200, 30, 30, 0));

		$path = $this->src . '/src-' . bin2hex(random_bytes(3)) . '.' . $ext;

		$ok = match ($ext) {
			'png'  => imagepng($img, $path),
			'jpg'  => imagejpeg($img, $path),
			'webp' => imagewebp($img, $path),
			'gif'  => imagegif($img, $path),
		};

		$this->assertTrue($ok, 'Test image could not be created.');

		return $path;
	}

	/**
	 * An upload that does not depend on is_uploaded_file() (CLI has none).
	 */
	private function upload(string $path, ?string $clientName = null, ?int $size = null): UploadedFile
	{
		return new class ($path, $clientName ?? basename($path), null, $size, UPLOAD_ERR_OK) extends UploadedFile {
			public function isValid(): bool
			{
				return true;
			}
		};
	}

	/**
	 * @return array{0:int, 1:int}
	 */
	private function dimensions(string $relative): array
	{
		$info = getimagesize($this->root . '/' . $relative);

		$this->assertIsArray($info, 'Stored file is not a readable image: ' . $relative);

		return [$info[0], $info[1]];
	}

	private function themeFile(string $theme, string $file): void
	{
		$path = $this->root . '/themes/' . $theme . '/' . $file;

		if (! is_dir(dirname($path))) {
			mkdir(dirname($path), 0775, true);
		}

		file_put_contents($path, 'x');
	}

	private function removeDirectory(string $dir): void
	{
		if (! is_dir($dir)) {
			return;
		}

		foreach (scandir($dir) ?: [] as $entry) {
			if ($entry === '.' || $entry === '..') {
				continue;
			}

			$path = $dir . '/' . $entry;

			is_dir($path) && ! is_link($path) ? $this->removeDirectory($path) : @unlink($path);
		}

		@rmdir($dir);
	}
}