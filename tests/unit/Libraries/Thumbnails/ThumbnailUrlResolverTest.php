<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Thumbnails;

use App\Libraries\Storage\StorageInterface;
use App\Libraries\Storage\StorageManager;
use App\Libraries\Thumbnails\ThumbnailUrlResolver;
use CodeIgniter\Test\CIUnitTestCase;
use DateTimeInterface;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The resolver must build URLs from the row alone (contract section 13).
 *
 * @internal
 */
final class ThumbnailUrlResolverTest extends CIUnitTestCase
{
	/** @var list<string> */
	private array $calls = [];

	private ?string $publicBase = 'https://cdn.example.com/';

	private ThumbnailUrlResolver $resolver;

	protected function setUp(): void
	{
		parent::setUp();

		$this->calls = [];

		$spy = new class ($this) implements StorageInterface {
			public function __construct(private ThumbnailUrlResolverTest $test)
			{
			}

			public function publicUrl(string $path): ?string
			{
				$this->test->record('publicUrl');

				return $this->test->publicBase() === null ? null : $this->test->publicBase() . $path;
			}

			public function writeStream(string $path, mixed $stream, array $config = []): void { $this->test->record('writeStream'); }
			public function readStream(string $path): mixed { $this->test->record('readStream'); return null; }
			public function delete(string $path): void { $this->test->record('delete'); }
			public function exists(string $path): bool { $this->test->record('exists'); return true; }
			public function mimeType(string $path): string { $this->test->record('mimeType'); return ''; }
			public function fileSize(string $path): int { $this->test->record('fileSize'); return 0; }
			public function temporaryUrl(string $path, DateTimeInterface $expiresAt, array $options = []): ?string { $this->test->record('temporaryUrl'); return null; }
			public function localPath(string $path): ?string { $this->test->record('localPath'); return null; }
			public function setVisibility(string $path, string $visibility): void { $this->test->record('setVisibility'); }
		};

		$manager = new class ($spy) extends StorageManager {
			public function __construct(private StorageInterface $disk)
			{
			}

			public function disk(?string $name = null): StorageInterface
			{
				return $this->disk;
			}
		};

		$this->resolver = new ThumbnailUrlResolver($manager);
	}

	public function record(string $call): void
	{
		$this->calls[] = $call;
	}

	public function publicBase(): ?string
	{
		return $this->publicBase;
	}

	public function testPublicAssetUsesTheDirectUrl(): void
	{
		$this->assertSame(
			'https://cdn.example.com/thumbnails/2026/12/a-s.webp',
			$this->resolver->url($this->row('public'), 'small')
		);
	}

	public function testPublicAssetWithoutPublicUrlUsesTheEndpoint(): void
	{
		$this->publicBase = null;

		$this->assertSame(
			site_url('media/5/large'),
			$this->resolver->url($this->row('public'), 'large')
		);
	}

	#[DataProvider('protectedAccess')]
	public function testNonPublicAssetNeverGetsADirectUrl(string $access): void
	{
		$url = $this->resolver->url($this->row($access), 'small');

		$this->assertSame(site_url('media/5/small'), $url);
		$this->assertNotContains('publicUrl', $this->calls);
		$this->assertStringNotContainsString('cdn.example.com', (string) $this->resolver->srcset($this->row($access)));
	}

	public static function protectedAccess(): iterable
	{
		yield 'authenticated' => ['authenticated'];
		yield 'private'       => ['private'];
		yield 'unknown'       => ['whatever'];
		yield 'missing'       => [''];
	}

	public function testVariantFallsBackToTheNearestAvailable(): void
	{
		$row = $this->row('public', ['small', 'large']);

		$this->assertSame('thumbnails/2026/12/a-l.webp', $this->resolver->variantPath($row, 'medium'));
		$this->assertSame('large', $this->resolver->variantName($row, 'medium'));
		$this->assertSame('small', $this->resolver->variantName($row, 'small'));
		$this->assertSame('small', $this->resolver->variantName($this->row('public', ['small']), 'large'));
		$this->assertNull($this->resolver->url($this->row('public', []), 'small'));
	}

	public function testSrcsetListsOneCandidatePerWidthSortedAscending(): void
	{
		$srcset = $this->resolver->srcset($this->row('public'));

		$this->assertSame(
			'https://cdn.example.com/thumbnails/2026/12/a-s.webp 150w, '
			. 'https://cdn.example.com/thumbnails/2026/12/a-m.webp 480w, '
			. 'https://cdn.example.com/thumbnails/2026/12/a-l.webp 1024w',
			$srcset
		);
	}

	public function testDimensionComesFromMetadata(): void
	{
		$row = $this->row('public');

		$this->assertSame(150, $this->resolver->dimension($row, 'small', 'width'));
		$this->assertSame(1024, $this->resolver->dimension($row, 'large', 'width'));
		$this->assertNull($this->resolver->dimension($row, 'small', 'depth'));
	}

	public function testResolvingNeverTouchesStorage(): void
	{
		foreach (['public', 'authenticated', 'private'] as $access) {
			$row = $this->row($access);
			$this->resolver->url($row, 'small');
			$this->resolver->url($row, 'large');
			$this->resolver->srcset($row);
			$this->resolver->dimension($row, 'medium', 'height');
		}

		$io = array_diff($this->calls, ['publicUrl']);

		$this->assertSame([], $io, 'Only publicUrl() (pure path math) may be called while rendering.');
	}

	// ------------------------------------------------------------------

	/**
	 * @param list<string> $names
	 * @return array<string, mixed>
	 */
	private function row(string $access, array $names = ['small', 'medium', 'large']): array
	{
		$sizes    = ['small' => [150, 150, 's'], 'medium' => [480, 360, 'm'], 'large' => [1024, 768, 'l']];
		$variants = [];

		foreach ($names as $name) {
			[$w, $h, $s] = $sizes[$name];
			$variants[$name] = [
				'path'   => 'thumbnails/2026/12/a-' . $s . '.webp',
				'width'  => $w,
				'height' => $h,
				'size'   => 100,
			];
		}

		return [
			'id'       => 5,
			'access'   => $access,
			'metadata' => json_encode(['source' => 'manual', 'owner_id' => 1, 'source_file_id' => null, 'variants' => $variants]),
		];
	}
}
