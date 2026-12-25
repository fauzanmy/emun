<?php

declare(strict_types=1);

namespace Tests\Integration\ItemFiles;

use App\Libraries\Files\ItemFileUploader;
use App\Libraries\Items\ItemPurger;
use App\Libraries\Storage\StorageManager;
use App\Libraries\Thumbnails\ThumbnailService;
use App\Models\ItemFileModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * How the file uploader, deleter and purger treat thumbnail assets.
 *
 * @internal
 */
final class ItemFileUploaderThumbnailTest extends CIUnitTestCase
{
	use DatabaseTestTrait;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private string $base;
	private StorageManager $storage;
	private ItemFileUploader $uploader;
	private ThumbnailService $thumbnails;
	private int $userId;
	private int $itemA;
	private int $itemB;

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

		foreach (['item_files', 'item_counters', 'items', 'collections', 'users'] as $table) {
			$this->db->table($table)->emptyTable();
		}

		$this->db->table('users')->insert(['username' => 'tester', 'active' => 1]);
		$this->userId = (int) $this->db->insertID();
		$this->itemA  = $this->createItem();
		$this->itemB  = $this->createItem();

		$this->base = sys_get_temp_dir() . '/emun-uploader-thumb-' . bin2hex(random_bytes(4));
		mkdir($this->base . '/in', 0775, true);

		$config                                = new Storage();
		$config->disks['local']['root']        = $this->base . '/protected';
		$config->disks['local']['public_root'] = $this->base . '/public';

		$this->storage    = new StorageManager($config);
		$this->thumbnails = new ThumbnailService($this->storage);
		$this->uploader   = new ItemFileUploader($this->storage, $this->thumbnails);
	}

	protected function tearDown(): void
	{
		$this->removeDirectory($this->base);

		parent::tearDown();
	}

	// ------------------------------------------------------------------
	// Upload
	// ------------------------------------------------------------------

	public function testPrimaryImageOriginalCreatesItsThumbnail(): void
	{
		$result = $this->uploader->upload($this->itemA, $this->image(), 'original', true);

		$this->assertFalse($result['thumbnail_failed']);

		$rows = $this->thumbnails->itemRows($this->itemA);
		$this->assertCount(1, $rows);

		$metadata = ItemFileModel::decodeMetadata($rows[0]['metadata']);
		$this->assertSame('generated', $metadata['source']);
		$this->assertSame($result['file_id'], $metadata['source_file_id']);
		$this->assertStringStartsWith('thumbnails/', $rows[0]['path']);

		// The original stays where the uploader put it, as an original.
		$original = (new ItemFileModel())->find($result['file_id']);
		$this->assertSame('original', $original['kind']);
		$this->assertStringStartsWith('images/', $original['path']);
		$this->assertFileExists($this->base . '/protected/' . $original['path']);
	}

	public function testNonPrimaryOriginalAndAttachmentCreateNoThumbnail(): void
	{
		$this->uploader->upload($this->itemA, $this->image(), 'original', false);
		$this->uploader->upload($this->itemA, $this->image(), 'attachment');

		$this->assertSame([], $this->thumbnails->itemRows($this->itemA));
	}

	public function testThumbnailCannotBeUploadedAsAFile(): void
	{
		$before = $this->stored();

		try {
			$this->uploader->upload($this->itemA, $this->image(), 'thumbnail');
			$this->fail('Expected an exception.');
		} catch (RuntimeException $e) {
			$this->assertSame('Invalid file kind.', $e->getMessage());
		}

		$this->assertSame($before, $this->stored());
		$this->assertSame([], $this->thumbnails->itemRows($this->itemA));
	}

	public function testAThumbnailFailureNeverFailsTheUpload(): void
	{
		$broken = $this->createMock(ThumbnailService::class);
		$broken->method('createFromOriginal')->willThrowException(new RuntimeException('engine down'));

		$uploader = new ItemFileUploader($this->storage, $broken);
		$result   = $uploader->upload($this->itemA, $this->image(), 'original', true);

		$this->assertTrue($result['thumbnail_failed']);
		$this->assertNotNull((new ItemFileModel())->find($result['file_id']));
		$this->assertFileExists($this->base . '/protected/' . $result['path']);
	}

	// ------------------------------------------------------------------
	// Changing the kind
	// ------------------------------------------------------------------

	public function testAFileCannotBecomeAThumbnail(): void
	{
		$result = $this->uploader->upload($this->itemA, $this->image(), 'attachment');

		$this->expectException(RuntimeException::class);

		$this->uploader->updateFileKind($result['file_id'], 'thumbnail', false);
	}

	public function testAThumbnailRowCannotChangeKind(): void
	{
		$this->uploader->upload($this->itemA, $this->image(), 'original', true);
		$row = $this->thumbnails->itemRows($this->itemA)[0];

		try {
			$this->uploader->updateFileKind((int) $row['id'], 'attachment', false);
			$this->fail('Expected an exception.');
		} catch (RuntimeException) {
			// expected
		}

		$this->assertSame('thumbnail', (new ItemFileModel())->find((int) $row['id'])['kind']);
	}

	public function testOriginalAndAttachmentCanStillBeExchanged(): void
	{
		$result = $this->uploader->upload($this->itemA, $this->image(), 'attachment');

		$this->assertSame(['updated' => true], $this->uploader->updateFileKind($result['file_id'], 'original', true));
		$this->assertSame('original', (new ItemFileModel())->find($result['file_id'])['kind']);
	}

	// ------------------------------------------------------------------
	// Changing the access
	// ------------------------------------------------------------------

	public function testRestrictingAnOriginalRestrictsItsGeneratedThumbnailEverywhere(): void
	{
		$fileId = $this->uploader->upload($this->itemA, $this->image(), 'original', true)['file_id'];
		$row    = $this->thumbnails->itemRows($this->itemA)[0];
		$this->thumbnails->reuse($this->itemB, (int) $row['id']);
		$this->assertSame('public', $row['access']);
		$this->assertFileExists($this->base . '/public/' . $row['path']);

		$this->uploader->updateFileKind($fileId, 'original', true, 'private');

		$this->assertSame('private', $this->thumbnails->itemRows($this->itemA)[0]['access']);
		$this->assertSame('private', $this->thumbnails->itemRows($this->itemB)[0]['access']);

		foreach (ThumbnailService::objectPaths(ItemFileModel::decodeMetadata($row['metadata'])) as $path) {
			$this->assertFileDoesNotExist($this->base . '/public/' . $path);
		}

		$this->assertTrue($this->storage->disk()->exists($row['path']));
	}

	public function testManualAndUnrelatedThumbnailsAreNotRestricted(): void
	{
		$fileId = $this->uploader->upload($this->itemA, $this->image(), 'original', true)['file_id'];
		$this->uploader->upload($this->itemB, $this->image(), 'original', true);
		$this->thumbnails->createFromUpload($this->itemA, $this->image()->getTempName(), 'cover.jpg', $this->userId, 'public');

		$this->uploader->updateFileKind($fileId, 'original', true, 'private');

		$this->assertSame('private', (new ItemFileModel())->find($fileId)['access']);
		$this->assertSame('public', $this->thumbnails->itemRows($this->itemA)[0]['access']);
		$this->assertSame('public', $this->thumbnails->itemRows($this->itemB)[0]['access']);
	}

	public function testAThumbnailIsNeverMadeMoreOpen(): void
	{
		$fileId = $this->uploader->upload($this->itemA, $this->image(), 'original', true)['file_id'];
		$access = fn (): string => $this->thumbnails->itemRows($this->itemA)[0]['access'];

		$this->uploader->updateFileKind($fileId, 'original', true, 'authenticated');
		$this->assertSame('authenticated', $access());

		$this->uploader->updateFileKind($fileId, 'original', true, 'public');
		$this->assertSame('authenticated', $access());

		// Already stricter than the new access of the original.
		$this->thumbnails->setAccess($this->thumbnails->itemRows($this->itemA)[0]['path'], 'private');
		$this->uploader->updateFileKind($fileId, 'original', true, 'authenticated');
		$this->assertSame('private', $access());
	}

	public function testSavingWithoutTighteningKeepsAThumbnailPublishedOnPurpose(): void
	{
		$fileId = $this->uploader->upload($this->itemA, $this->image(), 'original', true)['file_id'];
		$this->uploader->updateFileKind($fileId, 'original', true, 'private');
		$this->thumbnails->setAccess($this->thumbnails->itemRows($this->itemA)[0]['path'], 'public');

		$this->uploader->updateFileKind($fileId, 'original', false, 'private');

		$this->assertSame('public', $this->thumbnails->itemRows($this->itemA)[0]['access']);
	}

	public function testTheOriginalIsNotChangedWhenItsThumbnailCannotBeRestricted(): void
	{
		$fileId = $this->uploader->upload($this->itemA, $this->image(), 'original', true)['file_id'];
		$broken = $this->createMock(ThumbnailService::class);
		$broken->method('tightenGenerated')->willThrowException(new RuntimeException('storage down'));

		try {
			(new ItemFileUploader($this->storage, $broken))->updateFileKind($fileId, 'original', true, 'private');
			$this->fail('Expected an exception.');
		} catch (RuntimeException $e) {
			$this->assertSame('storage down', $e->getMessage());
		}

		$this->assertSame('public', (new ItemFileModel())->find($fileId)['access']);
	}

	// ------------------------------------------------------------------
	// Deleting
	// ------------------------------------------------------------------

	public function testDeletingAThumbnailRowKeepsFilesUsedElsewhere(): void
	{
		$this->uploader->upload($this->itemA, $this->image(), 'original', true);
		$rowA = $this->thumbnails->itemRows($this->itemA)[0];
		$this->thumbnails->reuse($this->itemB, (int) $rowA['id']);
		$files = $this->stored();

		$this->uploader->deleteFile((int) $rowA['id']);

		$this->assertSame([], $this->thumbnails->itemRows($this->itemA));
		$this->assertCount(1, $this->thumbnails->itemRows($this->itemB));
		$this->assertSame($files, $this->stored());

		$this->uploader->deleteFile((int) $this->thumbnails->itemRows($this->itemB)[0]['id']);

		// Only the original is left in storage.
		$this->assertCount(1, $this->stored());
	}

	public function testDeletingTheOriginalKeepsItsThumbnail(): void
	{
		$result = $this->uploader->upload($this->itemA, $this->image(), 'original', true);

		$this->uploader->deleteFile($result['file_id']);

		$this->assertCount(1, $this->thumbnails->itemRows($this->itemA));
		$this->assertFileDoesNotExist($this->base . '/protected/' . $result['path']);
		$this->assertNotSame([], $this->stored());
	}

	// ------------------------------------------------------------------
	// Purging an item
	// ------------------------------------------------------------------

	public function testPurgeKeepsAThumbnailUsedByAnotherItemAndDeletesItWithTheLastOne(): void
	{
		$this->uploader->upload($this->itemA, $this->image(), 'original', true);
		$row = $this->thumbnails->itemRows($this->itemA)[0];
		$this->thumbnails->reuse($this->itemB, (int) $row['id']);
		$this->trash($this->itemA);
		$this->trash($this->itemB);

		$purger = new ItemPurger($this->storage);
		$thumbs = array_values(array_filter($this->stored(), static fn (string $f): bool => str_contains($f, '/thumbnails/')));

		$this->assertNotSame([], $thumbs);
		$this->assertTrue($purger->purge($this->itemA));

		foreach ($thumbs as $file) {
			$this->assertFileExists($file);
		}

		$this->assertTrue($purger->purge($this->itemB));

		foreach ($thumbs as $file) {
			$this->assertFileDoesNotExist($file);
		}

		$this->assertSame([], $this->stored());
	}

	public function testPurgeKeepsAThumbnailUsedByATrashedItem(): void
	{
		$this->uploader->upload($this->itemA, $this->image(), 'original', true);
		$row = $this->thumbnails->itemRows($this->itemA)[0];
		$this->thumbnails->reuse($this->itemB, (int) $row['id']);
		$this->trash($this->itemA);
		$this->trash($this->itemB);
		$thumbs = array_values(array_filter($this->stored(), static fn (string $f): bool => str_contains($f, '/thumbnails/')));

		$this->assertTrue((new ItemPurger($this->storage))->purge($this->itemA));

		// itemB is trashed but still owns a row: the files stay for a restore.
		foreach ($thumbs as $file) {
			$this->assertFileExists($file);
		}
	}

	// ------------------------------------------------------------------
	// Helpers
	// ------------------------------------------------------------------

	private function createItem(): int
	{
		$this->db->table('items')->insert([
			'ulid'       => strtoupper(bin2hex(random_bytes(13))),
			'created_by' => $this->userId,
			'owner_id'   => $this->userId,
			'title'      => 'Test item',
			'slug'       => 'test-' . bin2hex(random_bytes(4)),
			'item_type'  => 'image',
			'status'     => 'draft',
		]);

		return (int) $this->db->insertID();
	}

	private function trash(int $itemId): void
	{
		$this->db->table('items')->where('id', $itemId)->update(['deleted_at' => date('Y-m-d H:i:s')]);
	}

	private function image(): UploadedFile
	{
		$path  = $this->base . '/in/' . bin2hex(random_bytes(4)) . '.jpg';
		$image = imagecreatetruecolor(2000, 1000);
		imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 200));
		imagejpeg($image, $path, 90);
		imagedestroy($image);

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
