<?php

declare(strict_types=1);

namespace Tests\Unit\Helpers;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class SiteHelperTest extends CIUnitTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		helper('site');
	}

	protected function tearDown(): void
	{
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

	public function testHeadTagsUseThePageDescriptionInsteadOfTheSiteOne(): void
	{
		setting()->set('Site.siteDesc', 'A home for papers');

		$html = site_head_tags(['description' => 'A study of book recommendations']);

		$this->assertStringContainsString('<meta name="description" content="A study of book recommendations">', $html);
		$this->assertStringContainsString('<meta property="og:description" content="A study of book recommendations">', $html);
		$this->assertStringNotContainsString('A home for papers', $html);
	}

	public function testHeadTagsPrintNoDescriptionWhenThePageHasAnEmptyOne(): void
	{
		setting()->set('Site.siteDesc', 'A home for papers');

		$html = site_head_tags(['description' => '   ']);

		$this->assertStringNotContainsString('name="description"', $html);
		$this->assertStringNotContainsString('og:description', $html);
		$this->assertStringNotContainsString('A home for papers', $html);
	}

	public function testHeadTagsEscapeThePageDescription(): void
	{
		$html = site_head_tags(['description' => '"><script>alert(4)</script>']);

		$this->assertStringNotContainsString('<script', $html);
	}

	public function testHeadTagsEscapeUserControlledValues(): void
	{
		setting()->set('Site.siteDesc', '"><script>alert(1)</script>');
		setting()->set('Site.siteTitle', '<script>alert(2)</script>');

		$html = site_head_tags(['title' => '"><img src=x onerror=alert(3)>']);

		$this->assertStringNotContainsString('<script', $html);
		$this->assertStringNotContainsString('<img', $html);
	}

	public function testHeadTagsPrintCitationTagsAfterTheSocialTags(): void
	{
		$html = site_head_tags(['citation' => [
			['name' => 'citation_title', 'content' => 'A Title'],
			['name' => 'citation_author', 'content' => 'Lestari, Rina'],
		]]);

		$this->assertStringContainsString(
			"<meta name=\"citation_title\" content=\"A Title\">\n<meta name=\"citation_author\" content=\"Lestari, Rina\">",
			$html
		);
		$this->assertGreaterThan(strpos($html, 'og:title'), strpos($html, 'citation_title'));
	}

	public function testHeadTagsEscapeCitationValues(): void
	{
		$html = site_head_tags(['citation' => [
			['name' => 'citation_title', 'content' => '"><script>alert(5)</script> & Co'],
			['name' => 'citation_"><b>', 'content' => 'x'],
		]]);

		$this->assertStringNotContainsString('<script', $html);
		$this->assertStringNotContainsString('<b>', $html);
		$this->assertStringContainsString('content="&quot;&gt;&lt;script&gt;alert(5)&lt;/script&gt; &amp; Co"', $html);
	}

	public function testHeadTagsPrintNoCitationTagsByDefault(): void
	{
		$this->assertStringNotContainsString('citation_', site_head_tags());
		$this->assertStringNotContainsString('citation_', site_head_tags(['citation' => []]));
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

	/** @return array<string, mixed> */
	private function thumbnailRow(string $access = 'public'): array
	{
		$variants = [];

		foreach (['s' => ['small', 300], 'm' => ['medium', 600], 'l' => ['large', 1200]] as $suffix => [$name, $width]) {
			$variants[$name] = [
				'path'   => 'thumbnails/2027/02/0123456789abcdef0123456789abcdef-' . $suffix . '.webp',
				'width'  => $width,
				'height' => intdiv($width, 2),
				'size'   => 100,
			];
		}

		return [
			'id'       => 5,
			'item_id'  => 73,
			'kind'     => 'thumbnail',
			'disk'     => 'local',
			'access'   => $access,
			'path'     => $variants['large']['path'],
			'metadata' => json_encode(['source' => 'generated', 'owner_id' => 1, 'variants' => $variants]),
		];
	}

	public function testThumbnailUrlUsesTheRequestedVariant(): void
	{
		$url = site_thumbnail_url($this->thumbnailRow(), 'medium');

		$this->assertStringEndsWith('thumbnails/2027/02/0123456789abcdef0123456789abcdef-m.webp', $url);
	}

	public function testThumbnailHelpersReturnEmptyWithoutAThumbnail(): void
	{
		$this->assertSame('', site_thumbnail_url(null));
		$this->assertSame('', site_thumbnail_srcset(null));
		$this->assertSame('', site_thumbnail_dimension(null, 'width'));
	}

	/**
	 * @dataProvider provideNonPublicAccess
	 */
	public function testThumbnailHelpersNeverExposeANonPublicThumbnail(string $access): void
	{
		$row = $this->thumbnailRow($access);

		$this->assertSame('', site_thumbnail_url($row, 'large'));
		$this->assertSame('', site_thumbnail_srcset($row));
		$this->assertSame('', site_thumbnail_dimension($row, 'width'));
	}

	/** @return array<string, array{string}> */
	public static function provideNonPublicAccess(): array
	{
		return ['authenticated' => ['authenticated'], 'private' => ['private']];
	}

	public function testThumbnailSrcsetListsOneCandidatePerWidth(): void
	{
		$srcset = site_thumbnail_srcset($this->thumbnailRow());

		$this->assertStringContainsString(' 300w', $srcset);
		$this->assertStringContainsString(' 600w', $srcset);
		$this->assertStringContainsString(' 1200w', $srcset);
		$this->assertSame(3, substr_count($srcset, 'w,') + 1);
	}

	public function testThumbnailDimensionComesFromTheVariant(): void
	{
		$row = $this->thumbnailRow();

		$this->assertSame('1200', site_thumbnail_dimension($row, 'width', 'large'));
		$this->assertSame('150', site_thumbnail_dimension($row, 'height', 'small'));
		$this->assertSame('', site_thumbnail_dimension($row, 'depth'));
	}

	public function testThumbnailWithBrokenMetadataDoesNotBreakRendering(): void
	{
		$row = $this->thumbnailRow();
		$row['metadata'] = 'not json';

		$this->assertSame('', site_thumbnail_url($row));
		$this->assertSame('', site_thumbnail_srcset($row));
	}

	public function testItemOgUsesThePublicLargeThumbnail(): void
	{
		$og = site_item_og(['id' => 73], $this->thumbnailRow());

		$this->assertStringEndsWith('-l.webp', $og['image']);
		$this->assertSame('summary', $og['card']);
		$this->assertSame('article', $og['type']);
	}

	public function testItemOgFallsBackToSiteImageWithoutThumbnail(): void
	{
		$og = site_item_og(['id' => 999999], null);

		$this->assertStringEndsWith('themes/default/images/og-default.png', $og['image']);
		$this->assertSame('summary_large_image', $og['card']);
	}

	public function testItemOgCarriesTheItemDescriptionWithCollapsedWhitespace(): void
	{
		$og = site_item_og(['id' => 999999, 'description' => "  A study of\n\n  book   recommendations  "], null);

		$this->assertSame('A study of book recommendations', $og['description']);
	}

	public function testItemOgDescriptionIsEmptyWithoutAnItemDescription(): void
	{
		setting()->set('Site.siteDesc', 'A home for papers');

		$this->assertSame('', site_item_og(['id' => 999999, 'description' => null], null)['description']);
		$this->assertSame('', site_item_og(['id' => 999999], $this->thumbnailRow())['description']);
	}

	public function testItemOgNeverExposesAPrivateThumbnail(): void
	{
		$og = site_item_og(['id' => 73], $this->thumbnailRow('private'));

		$this->assertStringEndsWith('themes/default/images/og-default.png', $og['image']);
	}
}
