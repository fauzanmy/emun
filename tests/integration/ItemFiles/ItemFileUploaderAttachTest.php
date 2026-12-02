<?php

declare(strict_types=1);

namespace Tests\Integration\ItemFiles;

use App\Libraries\ItemFileUploader;
use App\Libraries\Storage\StorageManager;
use App\Models\ItemFileModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * @internal
 */
final class ItemFileUploaderAttachTest extends CIUnitTestCase
{
	use DatabaseTestTrait;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;   // run all migrations (App + Shield)
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;  // recreate the test DB when migrations change

	private string $root;
	private StorageManager $storage;
	private ItemFileUploader $uploader;
	private int $userId;
	private int $itemA;
	private int $itemB;

	protected function setUp(): void
	{
		parent::setUp();

		foreach (['item_files', 'items', 'collections', 'users'] as $table) {
			$this->db->table($table)->emptyTable();
		}

		$this->db->table('users')->insert([
			'username' => 'tester',
			'active'   => 1,
		]);
		$this->userId = (int) $this->db->insertID();

		$this->itemA = $this->createItem();
		$this->itemB = $this->createItem();

		// Isolated local disk in a temporary directory.
		$this->root = sys_get_temp_dir() . '/emun-test-' . bin2hex(random_bytes(4));
		mkdir($this->root, 0775, true);

		$config                       = new Storage();
		$config->disks['local']['root'] = $this->root;

		$this->storage  = new StorageManager($config);
		$this->uploader = new ItemFileUploader($this->storage);
	}

	protected function tearDown(): void
	{
		$this->removeDirectory($this->root);

		parent::tearDown();
	}

	public function testAttachSharesPhysicalObjectWithoutCopying(): void
	{
		$source = $this->createThumbnail($this->itemA, 'manual');

		$this->uploader->attachManualThumbnail($this->itemB, $source['id']);

		$this->seeNumRecords(2, 'item_files', [
			'disk' => 'local',
			'path' => $source['path'],
		]);
		$this->seeInDatabase('item_files', [
			'item_id' => $this->itemB,
			'kind'    => 'thumbnail',
			'path'    => $source['path'],
		]);
		$this->assertTrue($this->storage->disk('local')->exists($source['path']));
	}

	public function testAttachReplacesGeneratedThumbnailOfTargetItem(): void
	{
		$manual    = $this->createThumbnail($this->itemA, 'manual');
		$generated = $this->createThumbnail($this->itemB, 'generated');

		$this->uploader->attachManualThumbnail($this->itemB, $manual['id']);

		$this->dontSeeInDatabase('item_files', ['id' => $generated['id']]);
		$this->assertFalse($this->storage->disk('local')->exists($generated['path']));
		$this->assertTrue($this->storage->disk('local')->exists($manual['path']));
	}

	public function testRemovingOneReferenceKeepsSharedFileUntilLastOne(): void
	{
		$source = $this->createThumbnail($this->itemA, 'manual');
		$this->uploader->attachManualThumbnail($this->itemB, $source['id']);

		$this->uploader->removeManualCover($this->itemA);

		$this->assertTrue($this->storage->disk('local')->exists($source['path']));
		$this->seeInDatabase('item_files', [
			'item_id' => $this->itemB,
			'path'    => $source['path'],
		]);

		$this->uploader->removeManualCover($this->itemB);

		$this->assertFalse($this->storage->disk('local')->exists($source['path']));
	}

	public function testAttachRejectsGeneratedThumbnail(): void
	{
		$generated = $this->createThumbnail($this->itemA, 'generated');

		try {
			$this->uploader->attachManualThumbnail($this->itemB, $generated['id']);
			$this->fail('Expected RuntimeException.');
		} catch (RuntimeException) {
			// Expected.
		}

		$this->seeNumRecords(0, 'item_files', ['item_id' => $this->itemB]);
	}

	public function testAttachRejectsMissingSource(): void
	{
		try {
			$this->uploader->attachManualThumbnail($this->itemB, 999999);
			$this->fail('Expected RuntimeException.');
		} catch (RuntimeException) {
			// Expected.
		}

		$this->seeNumRecords(0, 'item_files', ['item_id' => $this->itemB]);
	}

	public function testAttachIsIdempotent(): void
	{
		$source = $this->createThumbnail($this->itemA, 'manual');

		$this->uploader->attachManualThumbnail($this->itemB, $source['id']);
		$this->uploader->attachManualThumbnail($this->itemB, $source['id']);

		$this->seeNumRecords(1, 'item_files', [
			'item_id' => $this->itemB,
			'kind'    => 'thumbnail',
		]);
	}

	public function testSameChecksumDifferentPathIsNotTheSameObject(): void
	{
		$a = $this->createThumbnail($this->itemA, 'manual', 'same-checksum');
		$b = $this->createThumbnail($this->itemB, 'manual', 'same-checksum');

		$this->uploader->removeManualCover($this->itemA);

		$this->assertFalse($this->storage->disk('local')->exists($a['path']));
		$this->assertTrue($this->storage->disk('local')->exists($b['path']));
	}

	public function testSamePathOnDifferentDiskIsNotTheSameObject(): void
	{
		$a = $this->createThumbnail($this->itemA, 'manual');

		// Record only: pretends the same path exists on the s3 disk.
		$this->insertFile($this->itemB, 'attachment', null, 's3', $a['path'], 'x');

		$this->uploader->removeManualCover($this->itemA);

		$this->assertFalse($this->storage->disk('local')->exists($a['path']));
		$this->seeInDatabase('item_files', [
			'item_id' => $this->itemB,
			'disk'    => 's3',
			'path'    => $a['path'],
		]);
	}

	public function testManualThumbnailsOnlyExcludesGeneratedThumbnails(): void
	{
		$manual = $this->createThumbnail($this->itemA, 'manual');
		$this->createThumbnail($this->itemB, 'generated');

		$rows = (new ItemFileModel())->manualThumbnailsOnly()->findAll();

		$this->assertCount(1, $rows);
		$this->assertSame($manual['id'], (int) $rows[0]['id']);
	}

	public function testCountObjectReferencesCountsActiveItemsOnly(): void
	{
		$source = $this->createThumbnail($this->itemA, 'manual');
		$this->uploader->attachManualThumbnail($this->itemB, $source['id']);

		$objects = [['disk' => 'local', 'path' => $source['path']]];
		$key     = ItemFileModel::objectKey('local', $source['path']);

		$counts = (new ItemFileModel())->countObjectReferences($objects);
		$this->assertSame(2, $counts[$key]);

		// A soft-deleted item no longer counts as a user of the media.
		$this->db->table('items')
			->where('id', $this->itemB)
			->update(['deleted_at' => date('Y-m-d H:i:s')]);

		$counts = (new ItemFileModel())->countObjectReferences($objects);
		$this->assertSame(1, $counts[$key]);
	}

	public function testCountObjectReferencesHandlesMoreThanOneChunk(): void
	{
		$objects = [];

		for ($i = 0; $i < 120; $i++) {
			$path = 'images/2026/11/bulk-' . $i . '.jpg';

			// Records only; no physical files are needed here.
			$this->insertFile($this->itemA, 'thumbnail', 'manual', 'local', $path, 'c' . $i);

			$objects[] = ['disk' => 'local', 'path' => $path];
		}

		$counts = (new ItemFileModel())->countObjectReferences($objects);

		$this->assertCount(120, $counts);
		$this->assertSame(1, $counts[ItemFileModel::objectKey('local', 'images/2026/11/bulk-119.jpg')]);
	}

	// ------------------------------------------------------------------
	// Helpers
	// ------------------------------------------------------------------

	private function createItem(): int
	{
		$this->db->table('items')->insert([
			'ulid'        => strtoupper(bin2hex(random_bytes(13))),
			'uploaded_by' => $this->userId,
			'owner_id'    => $this->userId,
			'title'       => 'Test item',
			'slug'        => 'test-' . bin2hex(random_bytes(4)),
			'item_type'   => 'image',
			'status'      => 'draft',
		]);

		return (int) $this->db->insertID();
	}

	/**
	 * Create a thumbnail record plus its physical file on the local disk.
	 *
	 * @return array{id:int, path:string}
	 */
	private function createThumbnail(
		int $itemId,
		string $source,
		?string $checksum = null
	): array {
		$name = bin2hex(random_bytes(8));
		$path = $source === 'generated'
			? 'images/2026/11/thumbnails/' . $name . '.webp'
			: 'images/2026/11/' . $name . '.jpg';

		$stream = fopen('php://memory', 'rb+');
		fwrite($stream, 'fake-image');
		rewind($stream);
		$this->storage->disk('local')->writeStream($path, $stream);
		fclose($stream);

		$id = $this->insertFile(
			$itemId,
			'thumbnail',
			$source,
			'local',
			$path,
			$checksum ?? hash('sha256', $name)
		);

		return ['id' => $id, 'path' => $path];
	}

	private function insertFile(
		int $itemId,
		string $kind,
		?string $source,
		string $disk,
		string $path,
		string $checksum
	): int {
		$isWebp = str_ends_with($path, '.webp');

		return (int) (new ItemFileModel())->insert([
			'item_id'       => $itemId,
			'kind'          => $kind,
			'original_name' => 'test.jpg',
			'stored_name'   => basename($path),
			'is_primary'    => false,
			'disk'          => $disk,
			'path'          => $path,
			'mime_type'     => $isWebp ? 'image/webp' : 'image/jpeg',
			'extension'     => $isWebp ? 'webp' : 'jpg',
			'file_size'     => 10,
			'checksum'      => $checksum,
			'metadata'      => $source !== null
				? json_encode(['source' => $source])
				: null,
		]);
	}

	private function removeDirectory(string $dir): void
	{
		if (! is_dir($dir)) {
			return;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ($iterator as $entry) {
			$entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
		}

		rmdir($dir);
	}
}