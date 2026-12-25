<?php

declare(strict_types=1);

namespace Tests\Integration\ItemFiles;

use App\Libraries\Files\StoredObjectRemover;
use App\Libraries\Storage\StorageInterface;
use App\Libraries\Storage\StorageManager;
use App\Models\ItemFileModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * StoredObjectRemover and ItemFileModel::clearOtherPrimaryOriginals().
 *
 * @internal
 */
final class StoredObjectRemoverTest extends CIUnitTestCase
{
	use DatabaseTestTrait;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private string $base;
	private StorageManager $storage;
	private ItemFileModel $files;
	private int $itemId;
	private int $otherItem;

	protected function setUp(): void
	{
		parent::setUp();

		foreach (['item_files', 'item_counters', 'items', 'collections', 'users'] as $table) {
			$this->db->table($table)->emptyTable();
		}

		$this->db->table('users')->insert(['username' => 'remover-' . bin2hex(random_bytes(3)), 'active' => 1]);
		$userId = (int) $this->db->insertID();

		$this->itemId = $this->createItem($userId);
		$this->otherItem = $this->createItem($userId);

		$this->base = sys_get_temp_dir() . '/emun-remover-' . bin2hex(random_bytes(4));

		$config                                = new Storage();
		$config->default                       = 'local';
		$config->disks['local']['root']        = $this->base . '/protected';
		$config->disks['local']['public_root'] = $this->base . '/public';

		$this->storage = new StorageManager($config);
		$this->files   = new ItemFileModel();
	}

	protected function tearDown(): void
	{
		if (is_dir($this->base)) {
			$entries = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($this->base, RecursiveDirectoryIterator::SKIP_DOTS),
				RecursiveIteratorIterator::CHILD_FIRST
			);

			foreach ($entries as $entry) {
				$entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
			}

			rmdir($this->base);
		}

		parent::tearDown();
	}

	private function createItem(int $userId): int
	{
		$ulid = strtoupper(bin2hex(random_bytes(13)));

		$this->db->table('items')->insert([
			'ulid'       => $ulid,
			'created_by' => $userId,
			'owner_id'   => $userId,
			'title'      => 'Item',
			'slug'       => 'item-' . strtolower($ulid),
			'item_type'  => 'document',
			'status'     => 'draft',
		]);

		return (int) $this->db->insertID();
	}

	private function put(string $path): void
	{
		$stream = fopen('php://memory', 'r+b');
		fwrite($stream, 'content');
		rewind($stream);
		$this->storage->disk('local')->writeStream($path, $stream);
		fclose($stream);
	}

	private function exists(string $path): bool
	{
		return $this->storage->disk('local')->exists($path);
	}

	/**
	 * @param array<string, mixed> $overrides
	 */
	private function record(array $overrides): int
	{
		$this->db->table('item_files')->insert(array_merge([
			'item_id'       => $this->itemId,
			'kind'          => 'original',
			'original_name' => 'a.pdf',
			'stored_name'   => 'a.pdf',
			'is_primary'    => false,
			'access'        => 'public',
			'disk'          => 'local',
			'path'          => 'pdf/a.pdf',
			'mime_type'     => 'application/pdf',
			'extension'     => 'pdf',
			'file_size'     => 7,
			'checksum'      => str_repeat('a', 64),
			'created_at'    => date('Y-m-d H:i:s'),
		], $overrides));

		return (int) $this->db->insertID();
	}

	private function isPrimary(int $id): bool
	{
		$row = $this->db->table('item_files')->where('id', $id)->get()->getRowArray();

		return in_array($row['is_primary'], [true, 1, '1', 't'], true);
	}

	// ------------------------------------------------------------------
	// StoredObjectRemover
	// ------------------------------------------------------------------

	public function testDeletesObjectsNoRecordUses(): void
	{
		$this->put('pdf/gone.pdf');

		(new StoredObjectRemover($this->storage, $this->files))
			->removeUnreferenced([['disk' => 'local', 'path' => 'pdf/gone.pdf']]);

		$this->assertFalse($this->exists('pdf/gone.pdf'));
	}

	public function testKeepsAnObjectAnotherRecordStillUses(): void
	{
		$this->put('pdf/shared.pdf');
		$this->record(['path' => 'pdf/shared.pdf']);

		(new StoredObjectRemover($this->storage, $this->files))
			->removeUnreferenced([['disk' => 'local', 'path' => 'pdf/shared.pdf']]);

		$this->assertTrue($this->exists('pdf/shared.pdf'));
	}

	public function testTheSamePathOnAnotherDiskDoesNotCount(): void
	{
		$this->put('pdf/same.pdf');
		$this->record(['path' => 'pdf/same.pdf', 'disk' => 's3']);

		(new StoredObjectRemover($this->storage, $this->files))
			->removeUnreferenced([['disk' => 'local', 'path' => 'pdf/same.pdf']]);

		$this->assertFalse($this->exists('pdf/same.pdf'));
	}

	public function testDeletesEachObjectOnceAndNeverThrows(): void
	{
		$disk = $this->createMock(StorageInterface::class);
		$disk->expects($this->exactly(2))
			->method('delete')
			->willReturnCallback(static function (string $path): void {
				if ($path === 'pdf/broken.pdf') {
					throw new RuntimeException('permission denied');
				}
			});

		$storage = $this->createMock(StorageManager::class);
		$storage->method('disk')->willReturn($disk);

		(new StoredObjectRemover($storage, $this->files))->removeUnreferenced([
			['disk' => 'local', 'path' => 'pdf/broken.pdf'],
			['disk' => 'local', 'path' => 'pdf/twice.pdf'],
			['disk' => 'local', 'path' => 'pdf/twice.pdf'],
		]);
	}

	public function testAFailedReferenceCheckDeletesNothing(): void
	{
		$files = $this->createMock(ItemFileModel::class);
		$files->method('findReferencedObjects')->willThrowException(new RuntimeException('db down'));

		$this->put('pdf/kept.pdf');

		(new StoredObjectRemover($this->storage, $files))
			->removeUnreferenced([['disk' => 'local', 'path' => 'pdf/kept.pdf']]);

		$this->assertTrue($this->exists('pdf/kept.pdf'));
	}

	// ------------------------------------------------------------------
	// ItemFileModel::clearOtherPrimaryOriginals
	// ------------------------------------------------------------------

	public function testClearOtherPrimaryOriginalsTouchesOnlyOtherOriginalsOfTheItem(): void
	{
		$keep       = $this->record(['is_primary' => true]);
		$other      = $this->record(['is_primary' => true]);
		$attachment = $this->record(['is_primary' => true, 'kind' => 'attachment']);
		$foreign    = $this->record(['is_primary' => true, 'item_id' => $this->otherItem]);

		$this->assertTrue($this->files->clearOtherPrimaryOriginals($this->itemId, $keep));

		$this->assertTrue($this->isPrimary($keep));
		$this->assertFalse($this->isPrimary($other));
		$this->assertTrue($this->isPrimary($attachment));
		$this->assertTrue($this->isPrimary($foreign));
	}
}
