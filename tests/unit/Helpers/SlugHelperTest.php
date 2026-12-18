<?php

declare(strict_types=1);

namespace Tests\Unit\Helpers;

use CodeIgniter\Test\CIUnitTestCase;
use Config\App;

/**
 * @internal
 */
final class SlugHelperTest extends CIUnitTestCase
{
	protected function setUp(): void
	{
		parent::setUp();

		helper('slug');
	}

	public function testTransliteratesNonAsciiLetters(): void
	{
		$this->assertSame(
			'20171129-rybak-na-tonle-sap-w-kambodzy-6131-dxo',
			make_slug('20171129 Rybak na Tonle Sap w Kambodży 6131 DxO')
		);
	}

	public function testOtherScriptsAndSymbols(): void
	{
		$this->assertSame('strasse-cafe', make_slug('Straße — Café'));
		$this->assertSame('privet-mir', make_slug('Привет, мир!'));
	}

	public function testEmptyWhenNothingUsable(): void
	{
		$this->assertSame('', make_slug('   '));
		$this->assertSame('', make_slug('!!! ???'));
	}

	public function testSlugPassesPermittedUriChars(): void
	{
		$pattern = '/\A[' . config(App::class)->permittedURIChars . ']+\z/iu';

		foreach (['Kambodży', 'Ünïcödé Tëst', '東京 2024', 'Ærø ŁÓDŹ'] as $title) {
			$slug = make_slug($title);

			$this->assertNotSame('', $slug, $title);
			$this->assertMatchesRegularExpression('/\A[a-z0-9-]+\z/', $slug, $title);
			$this->assertMatchesRegularExpression($pattern, $slug, $title);
		}
	}
}
