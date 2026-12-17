<?php

declare(strict_types=1);

namespace Tests\Integration\Items;

use App\Libraries\Items\ItemPurger;
use App\Libraries\Items\ItemBulkActionService;
use App\Libraries\Metadata\MetadataService;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Services;
use PHPUnit\Framework\MockObject\MockObject;
use Tests\Support\ActsAsUser;

/**
 * Covers ItemBulkActionService paths the feature tests cannot reach
 * with real data: purge failures, schema errors on publish, and the
 * checks inside purgeTrashed().
 *
 * @internal
 */
final class ItemBulkActionServiceTest extends CIUnitTestCase
{
	use DatabaseTestTrait;
	use ActsAsUser;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private int $ownerId;
	private int $otherId;

	/** @var ItemPurger&MockObject */
	private ItemPurger $purger;

	protected function setUp(): void
	{
		parent::setUp();

		helper('auth');

		foreach (['item_tags', 'item_files', 'item_counters', 'items', 'collections', 'users'] as $table) {
			$this->db->table($table)->emptyTable();
		}

		$this->ownerId = $this->createUserRow();
		$this->otherId = $this->createUserRow();

		$this->purger = $this->createMock(ItemPurger::class);
	}

	protected function tearDown(): void
	{
		Services::reset(true);

		parent::tearDown();
	}

	private function createUserRow(): int
	{
		$this->db->table('users')->insert([
			'username' => 'bulk-' . bin2hex(random_bytes(3)),
			'active'   => 1,
		]);

		return (int) $this->db->insertID();
	}

	/**
	 * @param array<string, mixed> $overrides
	 */
	private function createItem(array $overrides = []): int
	{
		$ulid = strtoupper(bin2hex(random_bytes(13)));

		$this->db->table('items')->insert(array_merge([
			'ulid'            => $ulid,
			'created_by'      => $this->ownerId,
			'owner_id'        => $this->ownerId,
			'title'           => 'Bulk item',
			'slug'            => 'bulk-' . strtolower($ulid),
			'item_type'       => 'document',
			'status'          => 'draft',
			'metadata_schema' => 'general',
		], $overrides));

		return (int) $this->db->insertID();
	}

	private function createCollection(): int
	{
		$suffix = bin2hex(random_bytes(4));

		$this->db->table('collections')->insert([
			'created_by' => $this->ownerId,
			'name'       => 'Collection ' . $suffix,
			'slug'       => 'collection-' . $suffix,
			'visibility' => 'public',
		]);

		return (int) $this->db->insertID();
	}

	private function service(?MetadataService $metadata = null): ItemBulkActionService
	{
		return new ItemBulkActionService($this->purger, $metadata ?? service('metadata'));
	}

	private function itemStatus(int $id): string
	{
		return (string) $this->db->table('items')->where('id', $id)->get()->getRowArray()['status'];
	}

	public function testPublishReportsSchemaErrorsAndChangesNothing(): void
	{
		$this->actAs(['items.view.all', 'items.publish'], $this->ownerId);

		$itemId = $this->createItem(['collection_id' => $this->createCollection()]);

		$metadata = $this->createMock(MetadataService::class);
		$metadata->method('decode')->willReturn([]);
		$metadata->method('prepare')->willReturn([
			'metadata' => [],
			'errors'   => ['Creators is required.', 'Language is required.'],
			'schema'   => ['version' => 1],
		]);

		$outcome = $this->service($metadata)->run('publish', [(string) $itemId]);

		$this->assertSame([
			'level'   => 'error',
			'message' => 'Item #' . $itemId . ' cannot be published: Creators is required. Language is required.',
		], $outcome);
		$this->assertSame('draft', $this->itemStatus($itemId));
	}

	public function testForceDeleteReportsPartialFailureAsWarning(): void
	{
		$this->actAs(['items.view.all', 'items.force_delete'], $this->ownerId);

		$first  = $this->createItem(['deleted_at' => '2026-06-01 10:00:00']);
		$second = $this->createItem(['deleted_at' => '2026-06-01 10:00:00']);

		$this->purger->method('purge')->willReturnMap([
			[$first, true],
			[$second, false],
		]);

		$outcome = $this->service()->run('force_delete', [(string) $first, (string) $second]);

		$this->assertSame([
			'level'   => 'warning',
			'message' => '1 item(s) permanently deleted; 1 deletion(s) failed.',
		], $outcome);
	}

	public function testRunWithoutAnyViewPermissionIsNotFound(): void
	{
		$this->actAs(['items.delete'], $this->ownerId);

		$itemId = $this->createItem();

		$this->expectException(PageNotFoundException::class);

		$this->service()->run('delete', [(string) $itemId]);
	}

	public function testRunWithoutActionPermissionIsNotFound(): void
	{
		$this->actAs(['items.view.all'], $this->ownerId);

		$this->expectException(PageNotFoundException::class);

		$this->service()->run('archive', ['1']);
	}

	public function testInputErrorsComeBeforeThePermissionCheck(): void
	{
		// No permissions at all: input errors are still reported first.
		$this->actAs([], $this->ownerId);

		$this->assertSame('No items selected.', $this->service()->run('delete', [])['message']);
		$this->assertSame('No items selected.', $this->service()->run('delete', 'x')['message']);
		$this->assertSame('Invalid bulk action.', $this->service()->run('explode', ['1'])['message']);
	}

	public function testPurgeTrashedRequiresForceDeletePermission(): void
	{
		$this->actAs(['items.view.all'], $this->ownerId);

		$itemId = $this->createItem(['deleted_at' => '2026-06-01 10:00:00']);

		$this->purger->expects($this->never())->method('purge');

		$this->assertFalse($this->service()->purgeTrashed($itemId));
	}

	public function testPurgeTrashedSkipsItemsNotInTrash(): void
	{
		$this->actAs(['items.view.all', 'items.force_delete'], $this->ownerId);

		$itemId = $this->createItem();

		$this->purger->expects($this->never())->method('purge');

		$this->assertFalse($this->service()->purgeTrashed($itemId));
		$this->assertFalse($this->service()->purgeTrashed(999999));
	}

	public function testPurgeTrashedRefusesItemOutsideScope(): void
	{
		$this->actAs(['items.view.own', 'items.force_delete'], $this->ownerId);

		$itemId = $this->createItem([
			'owner_id'   => $this->otherId,
			'deleted_at' => '2026-06-01 10:00:00',
		]);

		$this->purger->expects($this->never())->method('purge');
		$this->expectException(PageNotFoundException::class);

		$this->service()->purgeTrashed($itemId);
	}

	public function testPurgeTrashedPurgesOwnTrashedItem(): void
	{
		$this->actAs(['items.view.own', 'items.force_delete'], $this->ownerId);

		$itemId = $this->createItem(['deleted_at' => '2026-06-01 10:00:00']);

		$this->purger->expects($this->once())
			->method('purge')
			->with($itemId)
			->willReturn(true);

		$this->assertTrue($this->service()->purgeTrashed($itemId));
	}
}
