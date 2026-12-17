<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Files;

use App\Libraries\Files\MimeDetector;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class MimeDetectorTest extends CIUnitTestCase
{
	private string $directory;

	protected function setUp(): void
	{
		parent::setUp();

		$this->directory = sys_get_temp_dir() . '/emun-mime-' . bin2hex(random_bytes(4));
		mkdir($this->directory);
	}

	protected function tearDown(): void
	{
		array_map('unlink', glob($this->directory . '/*') ?: []);
		rmdir($this->directory);

		parent::tearDown();
	}

	private function file(string $contents, string $name = 'sample.bin'): string
	{
		$path = $this->directory . '/' . $name;
		file_put_contents($path, $contents);

		return $path;
	}

	public function testDetectsTypeFromContentNotFromTheName(): void
	{
		$this->assertSame('application/pdf', MimeDetector::detect($this->file("%PDF-1.4\n%%EOF\n", 'a.txt')));
		$this->assertSame('text/plain', MimeDetector::detect($this->file("plain text\n", 'b.pdf')));
	}

	public function testDetectsImages(): void
	{
		$png = base64_decode(
			'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
			true
		);

		$this->assertSame('image/png', MimeDetector::detect($this->file((string) $png)));
	}

	public function testMissingFileOrDirectoryIsNull(): void
	{
		$this->assertNull(MimeDetector::detect($this->directory . '/missing.pdf'));
		$this->assertNull(MimeDetector::detect($this->directory));
	}
}
