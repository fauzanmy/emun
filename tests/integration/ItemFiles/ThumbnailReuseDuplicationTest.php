<?php

declare(strict_types=1);

namespace Tests\Integration\ItemFiles;

use App\Libraries\Files\ItemFileUploader;
use App\Libraries\Storage\StorageManager;
use App\Libraries\Thumbnails\ThumbnailService;
use App\Models\ItemFileModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Acceptance test for the v0.7.4 duplication bug.
 *
 * Reusing a thumbnail on PUBLIC items must never generate variants, write
 * any object, or create a per-item public copy: it only adds one row that
 * points at the existing path. The files go away with their last user, and
 * the original files are never touched.
 *
 * @internal
 */
final class ThumbnailReuseDuplicationTest extends CIUnitTestCase
{
	use DatabaseTestTrait;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private string $base;
	private string $legacyPublicDir;
	/** @var list<string> */
	private array $legacyBefore = [];
	private StorageManager $storage;
	private ThumbnailService $thumbnails;
	private ItemFileUploader $uploader;
	private int $userId;
	private int $collectionId;

	protected function setUp(): void
	{
		parent::setUp();

		if (! extension_loaded('gd')) {
			$this->markTestSkipped('GD is required.');
		}

		if (! $this->db->tableExists('item_files')) {
			$this->regressDatabase();
			$this->migrateDatabase();
		}

		foreach (['item_files', 'items', 'collections', 'users'] as $table) {
			$this->db->table($table)->emptyTable();
		}

		$this->db->table('users')->insert(['username' => 'tester', 'active' => 1]);
		$this->userId = (int) $this->db->insertID();

		$this->db->table('collections')->insert([
			'created_by' => $this->userId,
			'name'       => 'Public',
			'slug'       => 'public-' . bin2hex(random_bytes(3)),
			'visibility' => 'public',
		]);
		$this->collectionId = (int) $this->db->insertID();

		$this->base = sys_get_temp_dir() . '/emun-dup-' . bin2hex(random_bytes(4));
		mkdir($this->base . '/in', 0775, true);

		$config                                = new Storage();
		$config->disks['local']['root']        = $this->base . '/protected';
		$config->disks['local']['public_root'] = $this->base . '/public';

		$this->storage    = new StorageManager($config);
		$this->thumbnails = new ThumbnailService($this->storage);
		$this->uploader   = new ItemFileUploader($this->storage, $this->thumbnails);

		// v0.7.4 wrote per-item copies under FCPATH; nothing may appear there.
		$this->legacyPublicDir = rtrim(FCPATH, '/') . '/uploads/thumbnails';
		$this->legacyBefore    = $this->listFiles($this->legacyPublicDir);
	}

	protected function tearDown(): void
	{
		foreach (array_diff($this->listFiles($this->legacyPublicDir), $this->legacyBefore) as $file) {
			@unlink($file);
		}

		$this->removeDirectory($this->base);

		parent::tearDown();
	}

	public function testReusingAThumbnailOnPublicItemsCreatesNothing(): void
	{
		$itemA = $this->createPublicItem();
		$itemB = $this->createPublicItem();
		$itemC = $this->createPublicItem();

		$assetId = $this->thumbnails->createFromUpload($itemA, $this->image(), 'cover.jpg', $this->userId);
		$path    = (new ItemFileModel())->find($assetId)['path'];

		$before = $this->stored();

		$this->thumbnails->replaceWithAsset($itemB, $assetId);
		$this->thumbnails->replaceWithAsset($itemC, $assetId);
		$this->thumbnails->replaceWithAsset($itemC, $assetId);

		$paths = array_values(array_unique(array_column(
			$this->db->table('item_files')->select('path')->where('kind', 'thumbnail')->get()->getResultArray(),
			'path'
		)));

		$this->assertSame([$path], $paths, 'Reuse must not register any new path.');
		$this->assertSame($before, $this->stored(), 'Reuse must not write any object.');
		$this->assertSame($this->legacyBefore, $this->listFiles($this->legacyPublicDir), 'No per-item public copy.');
		$this->assertSame(3, $this->thumbnails->usageCount($path));
		$this->seeNumRecords(1, 'item_files', ['item_id' => $itemC, 'kind' => 'thumbnail']);
	}

	public function testAutomaticThumbnailOfAPublicItemCreatesOnlyOneSharedSet(): void
	{
		$item = $this->createPublicItem();

		$this->uploader->upload($item, $this->uploadedImage(), 'original', true);
		$row = $this->thumbnails->itemRows($item)[0];

		$metadata = ItemFileModel::decodeMetadata($row['metadata']);
		$thumbs   = array_filter($this->stored(), static fn (string $f): bool => str_contains($f, '/thumbnails/'));

		$this->assertCount(count($metadata['variants']), $thumbs);
		$this->assertSame($this->legacyBefore, $this->listFiles($this->legacyPublicDir));
	}

	public function testFilesLiveUntilTheLastUserAndTheOriginalIsNeverTouched(): void
	{
		$itemA = $this->createPublicItem();
		$itemB = $this->createPublicItem();

		$upload = $this->uploader->upload($itemA, $this->uploadedImage(), 'original', true);
		$asset  = $this->thumbnails->itemRows($itemA)[0];
		$this->thumbnails->replaceWithAsset($itemB, (int) $asset['id']);

		$original         = $this->base . '/protected/' . $upload['path'];
		$originalChecksum = hash_file('sha256', $original);

		$this->thumbnails->removeFromItem($itemA);
		$this->assertNotSame([], $this->thumbnailObjects(), 'Item B still uses the thumbnail.');

		$this->thumbnails->removeFromItem($itemB);
		$this->assertSame([], $this->thumbnailObjects(), 'The last user is gone: no thumbnail file is left.');

		$this->assertFileExists($original);
		$this->assertSame($originalChecksum, hash_file('sha256', $original));
		$this->assertNotNull((new ItemFileModel())->find($upload['file_id']));
	}

	public function testDeletingAnAssetFromTheGalleryRemovesItEverywhereButNeverTheOriginal(): void
	{
		$itemA = $this->createPublicItem();
		$itemB = $this->createPublicItem();

		$upload = $this->uploader->upload($itemA, $this->uploadedImage(), 'original', true);
		$asset  = $this->thumbnails->itemRows($itemA)[0];
		$this->thumbnails->replaceWithAsset($itemB, (int) $asset['id']);

		$affected = $this->thumbnails->deleteAsset((string) $asset['path']);

		$this->assertEqualsCanonicalizing([$itemA, $itemB], $affected);
		$this->assertSame([], $this->thumbnails->itemRows($itemA));
		$this->assertSame([], $this->thumbnails->itemRows($itemB));
		$this->assertSame([], $this->thumbnailObjects());
		$this->assertFileExists($this->base . '/protected/' . $upload['path']);
		$this->assertNotNull((new ItemFileModel())->find($upload['file_id']));
	}

	public function testReplacingOneItemsThumbnailLeavesTheSharedOneAlone(): void
	{
		$itemA = $this->createPublicItem();
		$itemB = $this->createPublicItem();

		$assetId = $this->thumbnails->createFromUpload($itemA, $this->image(), 'cover.jpg', $this->userId);
		$this->thumbnails->replaceWithAsset($itemB, $assetId);
		$shared = $this->thumbnailObjects();

		$this->thumbnails->createFromUpload($itemB, $this->image(), 'other.jpg', $this->userId);

		foreach ($shared as $file) {
			$this->assertFileExists($file);
		}
		$this->assertCount(1, $this->thumbnails->itemRows($itemA));
		$this->assertSame($assetId, (int) $this->thumbnails->itemRows($itemA)[0]['id']);
	}

	// ------------------------------------------------------------------

	private function createPublicItem(): int
	{
		$this->db->table('items')->insert([
			'ulid'          => strtoupper(bin2hex(random_bytes(13))),
			'created_by'    => $this->userId,
			'owner_id'      => $this->userId,
			'collection_id' => $this->collectionId,
			'title'         => 'Public item',
			'slug'          => 'pub-' . bin2hex(random_bytes(4)),
			'item_type'     => 'image',
			'status'        => 'published',
		]);

		return (int) $this->db->insertID();
	}

	/** A JPEG on disk, for createFromUpload(). */
	private function image(): string
	{
		$path  = $this->base . '/in/' . bin2hex(random_bytes(4)) . '.jpg';
		$image = imagecreatetruecolor(1600, 900);
		imagefill($image, 0, 0, imagecolorallocate($image, random_int(0, 255), 80, 40));
		imagejpeg($image, $path, 90);
		imagedestroy($image);

		return $path;
	}

	private function uploadedImage(): UploadedFile
	{
		$path = $this->image();

		// is_uploaded_file() is false outside a real HTTP upload.
		return new class ($path, 'photo.jpg', 'image/jpeg', (int) filesize($path), UPLOAD_ERR_OK) extends UploadedFile {
			public function isValid(): bool
			{
				return true;
			}
		};
	}

	/**
	 * @return list<string>
	 */
	private function thumbnailObjects(): array
	{
		return array_values(array_filter(
			$this->stored(),
			static fn (string $file): bool => str_contains($file, '/thumbnails/')
		));
	}

	/**
	 * @return list<string>
	 */
	private function stored(): array
	{
		return array_merge(
			$this->listFiles($this->base . '/protected'),
			$this->listFiles($this->base . '/public')
		);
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
