<?php

declare(strict_types=1);

namespace Tests\Unit\Config;

use CodeIgniter\Config\Factories;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use Config\Cookie;

/**
 * @internal
 */
final class ProxyConfigTest extends CIUnitTestCase
{
	private const KEYS = ['app.trustedProxies', 'app.trustedProxyHeader'];

	/**
	 * @var array<string, mixed>
	 */
	private array $backup = [];

	protected function setUp(): void
	{
		parent::setUp();

		foreach (self::KEYS as $key) {
			$this->backup[$key] = $_ENV[$key] ?? null;
			unset($_ENV[$key]);
		}
	}

	protected function tearDown(): void
	{
		foreach ($this->backup as $key => $value) {
			unset($_ENV[$key]);

			if ($value !== null) {
				$_ENV[$key] = $value;
			}
		}

		Factories::reset('config');

		parent::tearDown();
	}

	public function testTrustedProxiesAreReadFromTheEnvironment(): void
	{
		$_ENV['app.trustedProxies'] = '10.0.1.200, 192.168.5.0/24,';

		$this->assertSame([
			'10.0.1.200'     => 'X-Forwarded-For',
			'192.168.5.0/24' => 'X-Forwarded-For',
		], (new App())->proxyIPs);
	}

	public function testProxyHeaderCanBeChanged(): void
	{
		$_ENV['app.trustedProxies']     = '10.0.1.200';
		$_ENV['app.trustedProxyHeader'] = 'X-Real-IP';

		$this->assertSame(['10.0.1.200' => 'X-Real-IP'], (new App())->proxyIPs);
	}

	public function testCookiesAreSecureWhenTheBaseUrlIsHttps(): void
	{
		$app = new App();
		Factories::injectMock('config', 'App', $app);

		$app->baseURL = 'http://example.com/';
		$this->assertFalse((new Cookie())->secure);

		$app->baseURL = 'https://example.com/';
		$this->assertTrue((new Cookie())->secure);
	}
}
