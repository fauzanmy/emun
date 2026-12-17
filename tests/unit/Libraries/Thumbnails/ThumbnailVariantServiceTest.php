<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Thumbnails;

use App\Libraries\Images\ImageProcessingSettings;
use App\Libraries\Storage\LocalStorage;
use App\Libraries\Storage\StorageInterface;
use App\Libraries\Storage\StorageManager;
use App\Libraries\Thumbnails\ThumbnailService;
use App\Libraries\Thumbnails\ThumbnailVariantService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Storage;
use DateTimeInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * @internal
 */
final class ThumbnailVariantServiceTest extends CIUnitTestCase
{
	private string $base;
	private string $source;
	private StorageManager $storage;

	protected function setUp(): void
	{
		parent::setUp();

		if (! extension_loaded('gd')) {
			$this->markTestSkipped('GD is required.');
		}

		$this->base = sys_get_temp_dir() . '/emun-variants-test-' . bin2hex(random_bytes(4));
		mkdir($this->base, 0775, true);

		$this->source = $this->base . '/source.jpg';
		$image        = imagecreatetruecolor(2000, 1000);
		imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 200));
		imagejpeg($image, $this->source, 90);
		imagedestroy($image);

		$config                                = new Storage();
		$config->disks['local']['root']        = $this->base . '/protected';
		$config->disks['local']['public_root'] = $this->base . '/public';

		$this->storage = new StorageManager($config);
	}

	protected function tearDown(): void
	{
		$this->removeDirectory($this->base);

		parent::tearDown();
	}

	public function testGeneratesOneSetUnderThumbnailsAndKeepsTheSource(): void
	{
		$before = hash_file('sha256', $this->source);

		$result = $this->service()->generateFromFile($this->source);

		$this->assertSame(['large', 'medium', 'small'], array_keys($result['variants']));

		foreach ($result['variants'] as $variant) {
			$this->assertMatchesRegularExpression('#^thumbnails/\d{4}/\d{2}/[0-9a-f]{32}-[sml]\.(webp|jpg)$#', $variant['path']);
			$this->assertFileExists($this->base . '/protected/' . $variant['path']);
			$this->assertSame($variant['size'], filesize($this->base . '/protected/' . $variant['path']));
		}

		$this->assertSame($before, hash_file('sha256', $this->source));
		$this->assertCount(3, $this->listFiles($this->base . '/protected'));
		$this->assertSame([], $this->listFiles($this->base . '/public'));
	}

	public function testResultFitsThumbnailServiceMetadata(): void
	{
		$result = $this->service()->generateFromFile($this->source);

		$metadata = ThumbnailService::buildMetadata('generated', 1, $result['variants']);

		$this->assertContains($result['representative']['path'], ThumbnailService::objectPaths($metadata));
		$this->assertSame('large', $result['representative']['name']);
		$this->assertSame($result['variants']['large']['path'], $result['representative']['path']);
		$this->assertSame($result['variants']['large']['size'], $result['representative']['file_size']);
		$this->assertSame(
			hash_file('sha256', $this->base . '/protected/' . $result['representative']['path']),
			$result['representative']['checksum']
		);
	}

	public function testRespectsConfiguredVariantSizes(): void
	{
		$result = $this->service()->generateFromFile($this->source);

		$this->assertSame([150, 150], [$result['variants']['small']['width'], $result['variants']['small']['height']]);
		$this->assertSame(480, $result['variants']['medium']['width']);
		$this->assertSame(1024, $result['variants']['large']['width']);
	}

	public function testPublicAccessWritesToThePublicArea(): void
	{
		$result = $this->service()->generateFromFile($this->source, 'public');

		foreach ($result['variants'] as $variant) {
			$this->assertFileExists($this->base . '/public/' . $variant['path']);
		}
		$this->assertSame([], $this->listFiles($this->base . '/protected'));
	}

	public function testSmallIsAlwaysCreatedEvenWhenAllVariantsAreDisabled(): void
	{
		$result = $this->service($this->settings(false, false, false))->generateFromFile($this->source);

		$this->assertSame(['small'], array_keys($result['variants']));
		$this->assertSame('small', $result['representative']['name']);
	}

	public function testDisabledVariantsAreSkipped(): void
	{
		$result = $this->service($this->settings(true, false, true))->generateFromFile($this->source);

		$this->assertSame(['large', 'small'], array_keys($result['variants']));
	}

	public function testUnreadableSourceFailsWithoutLeavingFiles(): void
	{
		file_put_contents($this->base . '/broken.jpg', 'not an image');

		try {
			$this->service()->generateFromFile($this->base . '/broken.jpg');
			$this->fail('Expected RuntimeException.');
		} catch (RuntimeException) {
			// Expected.
		}

		$this->assertSame([], $this->listFiles($this->base . '/protected'));
		$this->assertFileExists($this->base . '/broken.jpg');
	}

	public function testFailureWhileWritingRemovesObjectsAlreadyWritten(): void
	{
		$failing = new class ($this->storage->disk('local')) implements StorageInterface {
			private int $writes = 0;

			public function __construct(private StorageInterface $inner)
			{
			}

			public function writeStream(string $path, mixed $stream, array $config = []): void
			{
				if (++$this->writes === 2) {
					throw new RuntimeException('disk full');
				}
				$this->inner->writeStream($path, $stream, $config);
			}

			public function readStream(string $path): mixed { return $this->inner->readStream($path); }
			public function delete(string $path): void { $this->inner->delete($path); }
			public function exists(string $path): bool { return $this->inner->exists($path); }
			public function mimeType(string $path): string { return $this->inner->mimeType($path); }
			public function fileSize(string $path): int { return $this->inner->fileSize($path); }
			public function temporaryUrl(string $path, DateTimeInterface $expiresAt, array $options = []): ?string { return null; }
			public function localPath(string $path): ?string { return $this->inner->localPath($path); }
			public function setVisibility(string $path, string $visibility): void { $this->inner->setVisibility($path, $visibility); }
			public function publicUrl(string $path): ?string { return null; }
		};

		$this->storage = new class ($failing) extends StorageManager {
			public function __construct(private StorageInterface $disk)
			{
			}

			public function disk(?string $name = null): StorageInterface
			{
				return $this->disk;
			}
		};

		try {
			$this->service()->generateFromFile($this->source);
			$this->fail('Expected RuntimeException.');
		} catch (RuntimeException $e) {
			$this->assertSame('disk full', $e->getMessage());
		}

		$this->assertSame([], $this->listFiles($this->base . '/protected'));
	}

	public function testGeneratesFromStorageObjectThatHasNoLocalPath(): void
	{
		$disk = $this->storage->disk('local');
		$stream = fopen($this->source, 'rb');
		$disk->writeStream('images/2026/12/original.jpg', $stream);
		fclose($stream);

		$remote = new class ($disk) implements StorageInterface {
			public function __construct(private StorageInterface $inner)
			{
			}

			public function writeStream(string $path, mixed $stream, array $config = []): void { $this->inner->writeStream($path, $stream, $config); }
			public function readStream(string $path): mixed { return $this->inner->readStream($path); }
			public function delete(string $path): void { $this->inner->delete($path); }
			public function exists(string $path): bool { return $this->inner->exists($path); }
			public function mimeType(string $path): string { return $this->inner->mimeType($path); }
			public function fileSize(string $path): int { return $this->inner->fileSize($path); }
			public function temporaryUrl(string $path, DateTimeInterface $expiresAt, array $options = []): ?string { return null; }
			public function localPath(string $path): ?string { return null; }
			public function setVisibility(string $path, string $visibility): void { $this->inner->setVisibility($path, $visibility); }
			public function publicUrl(string $path): ?string { return null; }
		};

		$this->storage = new class ($remote) extends StorageManager {
			public function __construct(private StorageInterface $disk)
			{
			}

			public function disk(?string $name = null): StorageInterface
			{
				return $this->disk;
			}
		};

		$result = $this->service()->generateFromStorage('images/2026/12/original.jpg');

		$this->assertCount(3, $result['variants']);
		$this->assertSame([], glob(sys_get_temp_dir() . '/emun-source-*') ?: []);
		$this->assertFileExists($this->base . '/protected/images/2026/12/original.jpg');
	}

	// ------------------------------------------------------------------

	private function service(?ImageProcessingSettings $settings = null): ThumbnailVariantService
	{
		return new ThumbnailVariantService($this->storage, null, $settings ?? $this->settings(true, true, true));
	}

	private function settings(bool $small, bool $medium, bool $large): ImageProcessingSettings
	{
		return new class ($small, $medium, $large) extends ImageProcessingSettings {
			public function __construct(private bool $small, private bool $medium, private bool $large)
			{
			}

			public function all(bool $refresh = false): array
			{
				$settings = (new \Config\Images())->defaults;

				$settings['variants']['small']['enabled']  = $this->small;
				$settings['variants']['medium']['enabled'] = $this->medium;
				$settings['variants']['large']['enabled']  = $this->large;

				return $settings;
			}
		};
	}

	/**
	 * @return list<string>
	 */
	private function listFiles(string $dir): array
	{
		if (! is_dir($dir)) {
			return [];
		}

		$files = [];
		foreach (new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
		) as $entry) {
			if ($entry->isFile()) {
				$files[] = $entry->getPathname();
			}
		}
		sort($files);

		return $files;
	}

	private function removeDirectory(string $dir): void
	{
		if (! is_dir($dir)) {
			return;
		}

		foreach (new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		) as $entry) {
			$entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
		}

		rmdir($dir);
	}
}
