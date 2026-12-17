<?php

declare(strict_types=1);

namespace Tests\Integration\Items;

use App\Libraries\Items\ItemPurger;
use App\Libraries\Storage\StorageManager;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Storage;

/**
 * @internal
 */
final class ItemPurgerTest extends CIUnitTestCase
{
	use DatabaseTestTrait;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = true;

	private string $root;
	private ItemPurger $purger;
	private int $userId;

	protected function setUp(): void
	{
		parent::setUp();

		foreach (['item_files', 'item_counters', 'items', 'collections', 'users'] as $table) {
			$this->db->table($table)->emptyTable();
		}

		$this->root = sys_get_temp_dir() . '/emun-purger-' . bin2hex(random_bytes(4));
		mkdir($this->root, 0750, true);

		$config                        = new Storage();
		$config->default               = 'local';
		$config->disks['local']['root'] = $this->root;

		$this->purger = new ItemPurger(new StorageManager($config));

		$this->db->table('users')->insert([
			'username' => 'purger-' . bin2hex(random_bytes(3)),
			'active'   => 1,
		]);

		$this->userId = (int) $this->db->insertID();
	}

	protected function tearDown(): void
	{
		$this->removeDirectory($this->root);

		parent::tearDown();
	}

	/*
	|--------------------------------------------------------------------------
	| Fixtures
	|--------------------------------------------------------------------------
	*/

	private function createItem(bool $trashed = true): int
	{
		$ulid = strtoupper(bin2hex(random_bytes(13)));

		$this->db->table('items')->insert([
			'ulid'       => $ulid,
			'created_by' => $this->userId,
			'owner_id'   => $this->userId,
			'title'      => 'Item ' . $ulid,
			'slug'       => 'item-' . strtolower($ulid),
			'item_type'  => 'document',
			'deleted_at' => $trashed ? date('Y-m-d H:i:s') : null,
		]);

		$id = (int) $this->db->insertID();

		$this->db->table('item_counters')->insert(['item_id' => $id]);

		return $id;
	}

	private function attachFile(
		int $itemId,
		string $path,
		bool $createPhysical = true,
		string $disk = 'local'
	): int {
		$this->db->table('item_files')->insert([
			'item_id'       => $itemId,
			'kind'          => 'original',
			'original_name' => basename($path),
			'stored_name'   => basename($path),
			'disk'          => $disk,
			'path'          => $path,
		]);

		if ($createPhysical) {
			$full = $this->root . '/' . $path;

			if (! is_dir(dirname($full))) {
				mkdir(dirname($full), 0750, true);
			}

			file_put_contents($full, 'data');
		}

		return (int) $this->db->insertID();
	}

	private function removeDirectory(string $dir): void
	{
		if (! is_dir($dir)) {
			return;
		}

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ($iterator as $entry) {
			$entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
		}

		rmdir($dir);
	}

	/*
	|--------------------------------------------------------------------------
	| Guards
	|--------------------------------------------------------------------------
	*/

	public function testReturnsFalseForMissingItem(): void
	{
		$this->assertFalse($this->purger->purge(999999));
	}

	public function testRefusesToPurgeItemThatIsNotInTrash(): void
	{
		$id = $this->createItem(false);
		$this->attachFile($id, 'items/a/file.pdf');

		$this->assertFalse($this->purger->purge($id));

		$this->seeInDatabase('items', ['id' => $id]);
		$this->seeInDatabase('item_files', ['item_id' => $id]);
		$this->assertFileExists($this->root . '/items/a/file.pdf');
	}

	/*
	|--------------------------------------------------------------------------
	| Purge behaviour
	|--------------------------------------------------------------------------
	*/

	public function testPurgesRecordsCountersAndPhysicalFiles(): void
	{
		$id = $this->createItem();
		$this->attachFile($id, 'items/b/one.pdf');
		$this->attachFile($id, 'items/b/two.pdf');

		$this->assertTrue($this->purger->purge($id));

		$this->dontSeeInDatabase('items', ['id' => $id]);
		$this->dontSeeInDatabase('item_files', ['item_id' => $id]);
		$this->dontSeeInDatabase('item_counters', ['item_id' => $id]);
		$this->assertFileDoesNotExist($this->root . '/items/b/one.pdf');
		$this->assertFileDoesNotExist($this->root . '/items/b/two.pdf');
	}

	public function testKeepsPhysicalFileStillReferencedByAnotherItem(): void
	{
		$first  = $this->createItem();
		$second = $this->createItem(false);

		$this->attachFile($first, 'items/shared/file.pdf');
		$this->attachFile($second, 'items/shared/file.pdf', false);

		$this->assertTrue($this->purger->purge($first));

		$this->dontSeeInDatabase('items', ['id' => $first]);
		$this->seeInDatabase('item_files', ['item_id' => $second]);
		$this->assertFileExists($this->root . '/items/shared/file.pdf');
	}

	public function testDoesNotAffectOtherItems(): void
	{
		$trashed = $this->createItem();
		$other   = $this->createItem(false);

		$this->attachFile($trashed, 'items/c/gone.pdf');
		$this->attachFile($other, 'items/d/stay.pdf');

		$this->purger->purge($trashed);

		$this->seeInDatabase('items', ['id' => $other]);
		$this->seeInDatabase('item_counters', ['item_id' => $other]);
		$this->assertFileExists($this->root . '/items/d/stay.pdf');
	}

	public function testSucceedsWhenPhysicalFileIsAlreadyMissing(): void
	{
		$id = $this->createItem();
		$this->attachFile($id, 'items/e/missing.pdf', false);

		$this->assertTrue($this->purger->purge($id));

		$this->dontSeeInDatabase('items', ['id' => $id]);
	}

	public function testPurgesItemWithoutFiles(): void
	{
		$id = $this->createItem();

		$this->assertTrue($this->purger->purge($id));

		$this->dontSeeInDatabase('items', ['id' => $id]);
	}

	public function testSkipsRecordsWithEmptyPathButStillPurges(): void
	{
		$id = $this->createItem();
		$this->attachFile($id, '', false);
		$this->attachFile($id, 'items/g/valid.pdf');

		$this->assertTrue($this->purger->purge($id));

		$this->dontSeeInDatabase('items', ['id' => $id]);
		$this->assertFileDoesNotExist($this->root . '/items/g/valid.pdf');
	}

	public function testDiskFailureDoesNotFailPurgeOrStopOtherFiles(): void
	{
		$id = $this->createItem();

		// Unknown disk first, so the loop must continue after the failure.
		$this->attachFile($id, 'items/h/ghost.pdf', false, 'ghost');
		$this->attachFile($id, 'items/h/real.pdf');

		$this->assertTrue($this->purger->purge($id));

		$this->dontSeeInDatabase('items', ['id' => $id]);
		$this->assertFileDoesNotExist($this->root . '/items/h/real.pdf');
	}

	public function testLegacyEmptyDiskFallsBackToLocal(): void
	{
		$id = $this->createItem();
		$this->attachFile($id, 'items/i/legacy.pdf', true, '');

		$this->assertTrue($this->purger->purge($id));

		$this->assertFileDoesNotExist($this->root . '/items/i/legacy.pdf');
	}
}