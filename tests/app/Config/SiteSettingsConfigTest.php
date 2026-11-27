<?php

declare(strict_types=1);

namespace Tests\App\Config;

use CodeIgniter\Test\CIUnitTestCase;
use Config\AuthGroups;
use Config\Services;
use Config\Site;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Config defaults, permissions and the validation rules used by Site Settings.
 *
 * @internal
 */
final class SiteSettingsConfigTest extends CIUnitTestCase
{
	protected function tearDown(): void
	{
		setting()->flush();

		parent::tearDown();
	}

	// ------------------------------------------------------------------
	// Config\Site
	// ------------------------------------------------------------------

	public function testEveryContractKeyHasADefault(): void
	{
		$keys = [
			'siteTitle', 'siteTagline', 'siteDesc', 'siteLogo', 'siteFavicon', 'contactEmail',
			'enableRegistration',
			'footerInfo', 'copyrightText',
			'socialFacebook', 'socialInstagram', 'socialTwitter', 'socialYoutube', 'socialLinkedin',
			'socialThreads', 'socialTiktok', 'socialWhatsApp', 'socialTelegram',
			'showRecentItems', 'recentItems', 'showCollections', 'showSearchForm',
			'ogImage', 'allowIndexing',
			'trackingCode',
		];

		foreach ($keys as $key) {
			$this->assertTrue(property_exists(Site::class, $key), $key);
		}
	}

	public function testDefaultsMatchTheContract(): void
	{
		$site = new Site();

		$this->assertSame('Emun', $site->siteTitle);
		$this->assertSame('A home for your digital collection', $site->siteTagline);

		// Empty asset values mean "use the active theme's default asset".
		$this->assertSame('', $site->siteLogo);
		$this->assertSame('', $site->siteFavicon);
		$this->assertSame('', $site->ogImage);

		$this->assertTrue($site->enableRegistration);
		$this->assertTrue($site->allowIndexing);
		$this->assertTrue($site->showRecentItems);
		$this->assertTrue($site->showCollections);
		$this->assertTrue($site->showSearchForm);
		$this->assertGreaterThanOrEqual(1, $site->recentItems);
		$this->assertLessThanOrEqual(50, $site->recentItems);
		$this->assertSame('', $site->trackingCode);
	}

	public function testStoredValuesAreNeverReplacedByDefaults(): void
	{
		// Fresh installation: defaults from Config\Site apply.
		$default = (new Site())->recentItems;

		$this->assertSame('Emun', setting('Site.siteTitle'));
		$this->assertSame($default, setting('Site.recentItems'));		// Fresh installation: defaults from Config\Site apply.
		$default = (new Site())->recentItems;

		$this->assertSame('Emun', setting('Site.siteTitle'));
		$this->assertSame($default, setting('Site.recentItems'));

		// Upgrade: values saved earlier win over Config\Site.
		setting()->set('Site.siteTitle', 'My Repository');
		setting()->set('Site.recentItems', 12);

		$this->assertSame('My Repository', setting('Site.siteTitle'));
		$this->assertSame(12, setting('Site.recentItems'));

		// Resetting (forget) goes back to Config\Site.
		setting()->forget('Site.siteTitle');

		$this->assertSame('Emun', setting('Site.siteTitle'));
		$this->assertSame(12, setting('Site.recentItems'));
	}

	// ------------------------------------------------------------------
	// Permissions
	// ------------------------------------------------------------------

	public function testAnalyticsPermissionIsOnlyForSuperadmin(): void
	{
		$config = new AuthGroups();

		$this->assertArrayHasKey('settings.analytics', $config->permissions);
		$this->assertContains('settings.analytics', $config->matrix['superadmin']);

		foreach (['admin', 'editor', 'author', 'user'] as $group) {
			$this->assertNotContains('settings.analytics', $config->matrix[$group], $group);
		}
	}

	public function testEveryMatrixPermissionIsDefined(): void
	{
		$config = new AuthGroups();

		foreach ($config->matrix as $group => $permissions) {
			foreach ($permissions as $permission) {
				$this->assertArrayHasKey($permission, $config->permissions, "{$group}: {$permission}");
			}
		}
	}

	public function testNewUsersJoinTheUserGroup(): void
	{
		$this->assertSame('user', (new AuthGroups())->defaultGroup);
	}

	// ------------------------------------------------------------------
	// Validation rules (same rule strings as SettingsController)
	// ------------------------------------------------------------------

	/**
	 * @return array<string, array{0:string, 1:bool}>
	 */
	public static function socialUrls(): array
	{
		return [
			'https url'            => ['https://facebook.com/emun', true],
			'https with @handle'   => ['https://youtube.com/@emun', true],
			'whatsapp link'        => ['https://wa.me/628123456789', true],
			'empty is allowed'     => ['', true],
			'javascript scheme'    => ['javascript:alert(1)', false],
			'data scheme'          => ['data:text/html,hello', false],
			'plain http'           => ['http://facebook.com/emun', false],
			'ftp'                  => ['ftp://example.com/file', false],
			'protocol-relative'    => ['//facebook.com/emun', false],
			'no scheme'            => ['facebook.com/emun', false],
		];
	}

	#[DataProvider('socialUrls')]
	public function testSocialUrlRule(string $value, bool $valid): void
	{
		$this->assertSame(
			$valid,
			$this->passes('permit_empty|max_length[500]|valid_url_strict[https]', $value)
		);
	}

	/**
	 * @return array<string, array{0:string, 1:bool}>
	 */
	public static function recentItemsValues(): array
	{
		return [
			'minimum'      => ['1', true],
			'maximum'      => ['50', true],
			'zero'         => ['0', false],
			'too many'     => ['51', false],
			'negative'     => ['-1', false],
			'not a number' => ['abc', false],
			'empty'        => ['', false],
		];
	}

	#[DataProvider('recentItemsValues')]
	public function testRecentItemsRule(string $value, bool $valid): void
	{
		$this->assertSame(
			$valid,
			$this->passes('required|is_natural_no_zero|less_than_equal_to[50]', $value)
		);
	}

	private function passes(string $rules, string $value): bool
	{
		$validation = Services::validation(null, false);
		$validation->setRules(['field' => $rules]);

		return $validation->run(['field' => $value]);
	}
}