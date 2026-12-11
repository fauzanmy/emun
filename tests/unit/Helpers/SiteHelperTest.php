<?php

declare(strict_types=1);

namespace Tests\Unit\Helpers;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class SiteHelperTest extends CIUnitTestCase
{
	/** Temporary document root, so the test never writes into public/. */
	private string $publicRoot;

	protected function setUp(): void
	{
		parent::setUp();

		helper('site');

		$this->publicRoot = sys_get_temp_dir() . '/emun-helper-' . bin2hex(random_bytes(4));
		mkdir($this->publicRoot . '/uploads/thumbnails', 0775, true);
	}

	protected function tearDown(): void
	{
		$this->removeDirectory($this->publicRoot . '/uploads/thumbnails');
		@rmdir($this->publicRoot . '/uploads');
		@rmdir($this->publicRoot);

		setting()->flush();

		parent::tearDown();
	}

	// ------------------------------------------------------------------
	// Social links
	// ------------------------------------------------------------------

	public function testSocialLinksKeepOnlyValidHttpsUrls(): void
	{
		setting()->set('Site.socialFacebook', 'https://facebook.com/emun');
		setting()->set('Site.socialInstagram', 'javascript:alert(1)');
		setting()->set('Site.socialTwitter', 'http://x.com/emun');
		setting()->set('Site.socialYoutube', '');
		setting()->set('Site.socialLinkedin', 'https://');
		setting()->set('Site.socialTiktok', 'data:text/html,<script>alert(1)</script>');
		setting()->set('Site.socialWhatsApp', 'https://wa.me/628123456789');

		$links = site_social_links();

		$this->assertSame(
			['socialFacebook', 'socialWhatsApp'],
			array_column($links, 'key')
		);
		$this->assertSame('https://facebook.com/emun', $links[0]['url']);
	}

	public function testSocialLinksAreEmptyByDefault(): void
	{
		$this->assertSame([], site_social_links());
	}

	// ------------------------------------------------------------------
	// Tracking code
	// ------------------------------------------------------------------

	public function testTrackingCodeIsReturnedTrimmed(): void
	{
		$snippet = '<script async src="https://example.com/t.js"></script>';
		setting()->set('Site.trackingCode', "  {$snippet}\n");

		$this->assertSame($snippet, site_tracking_code());
	}

	public function testTrackingCodeIsEmptyByDefault(): void
	{
		$this->assertSame('', site_tracking_code());
	}

	/**
	 * @return array<string, array{0:string}>
	 */
	public static function unsafeTrackingCode(): array
	{
		return [
			'closing body'  => ['<script>1</script></body>'],
			'html tag'      => ['<html><script>1</script>'],
			'head tag'      => ['<HEAD><script>1</script>'],
			'php open tag'  => ['<?php echo 1; ?>'],
			'short tag'     => ['<? echo 1; ?>'],
		];
	}

	/**
	 * @dataProvider unsafeTrackingCode
	 */
	public function testTrackingCodeThatBreaksThePageIsNotPrinted(string $code): void
	{
		setting()->set('Site.trackingCode', $code);

		$this->assertSame('', site_tracking_code());
	}

	// ------------------------------------------------------------------
	// Footer
	// ------------------------------------------------------------------

	public function testCopyrightFallsBackToYearAndTitle(): void
	{
		setting()->set('Site.siteTitle', 'Emun Test');

		$this->assertSame('© ' . date('Y') . ' Emun Test', site_copyright());
	}

	public function testCustomCopyrightWins(): void
	{
		setting()->set('Site.copyrightText', '  © 2026 My University  ');

		$this->assertSame('© 2026 My University', site_copyright());
	}

	public function testFooterInfoIsTrimmed(): void
	{
		setting()->set('Site.footerInfo', "  Open access\n");

		$this->assertSame('Open access', site_footer_info());
	}

	// ------------------------------------------------------------------
	// Head tags
	// ------------------------------------------------------------------

	public function testHeadTagsAllowIndexingByDefault(): void
	{
		$html = site_head_tags();

		$this->assertStringNotContainsString('noindex', $html);
		$this->assertStringContainsString('<meta property="og:type" content="website">', $html);
		$this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html);
		$this->assertStringContainsString('<link rel="icon"', $html);
	}

	public function testHeadTagsAddNoindexWhenIndexingIsOff(): void
	{
		setting()->set('Site.allowIndexing', false);

		$this->assertStringContainsString(
			'<meta name="robots" content="noindex, nofollow">',
			site_head_tags()
		);
	}

	public function testHeadTagsUseSiteDescriptionAndDefaultOgImage(): void
	{
		setting()->set('Site.siteDesc', 'A home for papers');

		$html = site_head_tags();

		$this->assertStringContainsString('<meta name="description" content="A home for papers">', $html);
		$this->assertStringContainsString('<meta property="og:description" content="A home for papers">', $html);
		$this->assertStringContainsString('themes/default/images/og-default.png', $html);
	}

	public function testHeadTagsEscapeUserControlledValues(): void
	{
		setting()->set('Site.siteDesc', '"><script>alert(1)</script>');
		setting()->set('Site.siteTitle', '<script>alert(2)</script>');

		$html = site_head_tags(['title' => '"><img src=x onerror=alert(3)>']);

		$this->assertStringNotContainsString('<script', $html);
		$this->assertStringNotContainsString('<img', $html);
	}

	public function testHeadTagsOnlyAcceptKnownOgTypeAndCard(): void
	{
		$html = site_head_tags(['type' => 'evil', 'card' => 'evil']);

		$this->assertStringContainsString('<meta property="og:type" content="website">', $html);
		$this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $html);
	}

	// ------------------------------------------------------------------
	// OG image selection for items
	// ------------------------------------------------------------------

	public function testItemOgUsesThePublicThumbnailWhenTheFileExists(): void
	{
		$name = bin2hex(random_bytes(16)) . '.webp';
		$createdAt = '2026-12-09 10:00:00';
		$this->createThumbnailFile(999999, $name, $createdAt);

		$og = site_item_og(
			['id' => 999999],
			[
				'disk'        => 'local',
				'stored_name' => $name,
				'created_at'  => $createdAt,
			],
			$this->publicRoot
		);

		$this->assertSame(base_url('uploads/thumbnails/2026/12/item-999999-' . pathinfo($name, PATHINFO_FILENAME) . '-s.' . pathinfo($name, PATHINFO_EXTENSION)), $og['image']);
		$this->assertSame('summary', $og['card']);
		$this->assertSame('article', $og['type']);
	}

	public function testThumbnailUrlUsesYearMonthAndVariantMetadata(): void
	{
		$url = site_thumbnail_url(73, [
			'disk'        => 'local',
			'stored_name' => '0123456789abcdef0123456789abcdef.webp',
			'created_at'  => '2027-02-03 04:05:06',
			'metadata'    => ['variant' => 'medium'],
		]);

		$this->assertSame(
			base_url('uploads/thumbnails/2027/02/item-73-0123456789abcdef0123456789abcdef-m.webp'),
			$url
		);
	}

	public function testItemOgFallsBackToSiteImageWithoutThumbnail(): void
	{
		$og = site_item_og(['id' => 999999], null);

		$this->assertStringEndsWith('themes/default/images/og-default.png', $og['image']);
		$this->assertSame('summary_large_image', $og['card']);
	}

	public function testItemOgNeverExposesAFileThatIsNotPublic(): void
	{
		// A thumbnail record whose file is not in the public folder.
		$og = site_item_og(['id' => 999999], ['stored_name' => 'does-not-exist.webp'], $this->publicRoot);

		$this->assertStringEndsWith('themes/default/images/og-default.png', $og['image']);
	}

	public function testItemOgIgnoresPathTraversalInStoredName(): void
	{
		$og = site_item_og(['id' => 999999], ['stored_name' => '../../index.php'], $this->publicRoot);

		$this->assertStringNotContainsString('index.php', $og['image']);
		$this->assertStringEndsWith('themes/default/images/og-default.png', $og['image']);
	}

	private function createThumbnailFile(
		int $itemId,
		string $name,
		string $createdAt
	): void {
		$relativePath = (new \App\Libraries\PublicThumbnailPath())
			->relativePath($itemId, [
				'stored_name' => $name,
				'created_at'  => $createdAt,
			], 'small');

		$path = $this->publicRoot
			. '/uploads/thumbnails/'
			. $relativePath;

		$directory = dirname($path);

		if (! is_dir($directory)) {
			mkdir($directory, 0775, true);
		}

		file_put_contents($path, 'x');
	}


	private function removeDirectory(string $directory): void
	{
		if (! is_dir($directory)) {
			return;
		}

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator(
				$directory,
				\FilesystemIterator::SKIP_DOTS
			),
			\RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ($iterator as $file) {
			if ($file->isDir()) {
				rmdir($file->getPathname());
			} else {
				unlink($file->getPathname());
			}
		}

		rmdir($directory);
	}
}