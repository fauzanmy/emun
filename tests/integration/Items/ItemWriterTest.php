<?php

declare(strict_types=1);

namespace Tests\Integration\Items;

use App\Libraries\Items\ItemWriter;
use App\Libraries\Tags\TagService;
use App\Models\ItemModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use RuntimeException;

/**
 * @internal
 */
final class ItemWriterTest extends CIUnitTestCase
{
	use DatabaseTestTrait;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private int $userId;

	protected function setUp(): void
	{
		parent::setUp();

		foreach (['item_tags', 'item_counters', 'items', 'tags', 'users'] as $table) {
			$this->db->table($table)->emptyTable();
		}

		$this->db->table('users')->insert([
			'username' => 'writer-' . bin2hex(random_bytes(3)),
			'active'   => 1,
		]);

		$this->userId = (int) $this->db->insertID();
	}

	/**
	 * @param array<string, mixed> $overrides
	 *
	 * @return array<string, mixed>
	 */
	private function itemData(array $overrides = []): array
	{
		$ulid = strtoupper(bin2hex(random_bytes(13)));

		return array_merge([
			'ulid'            => $ulid,
			'created_by'      => $this->userId,
			'owner_id'        => $this->userId,
			'title'           => 'Written item',
			'slug'            => 'written-' . strtolower($ulid),
			'item_type'       => 'document',
			'status'          => 'draft',
			'metadata_schema' => 'general',
		], $overrides);
	}

	private function createTag(string $name): int
	{
		$this->db->table('tags')->insert([
			'name' => $name,
			'slug' => strtolower($name) . '-' . bin2hex(random_bytes(3)),
		]);

		return (int) $this->db->insertID();
	}

	/**
	 * @return list<int>
	 */
	private function tagIdsOf(int $itemId): array
	{
		return array_map(
			static fn (array $row): int => (int) $row['tag_id'],
			$this->db->table('item_tags')->where('item_id', $itemId)->orderBy('tag_id')->get()->getResultArray()
		);
	}

	private function countItems(): int
	{
		return $this->db->table('items')->countAllResults();
	}

	private function writer(?TagService $tags = null): ItemWriter
	{
		return new ItemWriter(new ItemModel(), $tags);
	}

	/*
	|--------------------------------------------------------------------------
	| create
	|--------------------------------------------------------------------------
	*/

	public function testCreateInsertsItemAndSyncsTags(): void
	{
		$tag = $this->createTag('Alpha');

		$result = $this->writer()->create($this->itemData(), ['alpha']);

		$this->assertArrayHasKey('id', $result);
		$this->assertSame('Written item', $this->db->table('items')->where('id', $result['id'])->get()->getRowArray()['title']);
		$this->assertSame([$tag], $this->tagIdsOf($result['id']));
	}

	public function testCreateWithNullTagsDoesNotTouchTags(): void
	{
		$tags = $this->createMock(TagService::class);
		$tags->expects($this->never())->method('syncItemTagNames');

		$result = $this->writer($tags)->create($this->itemData(), null);

		$this->assertArrayHasKey('id', $result);
	}

	public function testCreateReturnsModelValidationErrors(): void
	{
		$result = $this->writer()->create($this->itemData(['title' => '']), []);

		$this->assertArrayHasKey('errors', $result);
		$this->assertArrayHasKey('title', $result['errors']);
		$this->assertSame(0, $this->countItems());
	}

	public function testCreateWithUnknownTagRollsBack(): void
	{
		$result = $this->writer()->create($this->itemData(), ['Missing']);

		$this->assertSame(
			['errors' => ['tags' => 'These tags do not exist yet: Missing. Ask an editor to create them, or remove them.']],
			$result
		);
		$this->assertSame(0, $this->countItems());
	}

	public function testCreateMakesMissingTagsWhenAllowed(): void
	{
		$result = $this->writer()->create($this->itemData(), ['Brand New'], true);

		$tagId = (int) $this->db->table('tags')->where('name', 'Brand New')->get()->getRowArray()['id'];

		$this->assertSame([$tagId], $this->tagIdsOf($result['id']));
	}

	public function testCreateRollsBackWhenTagSyncFails(): void
	{
		$tags = $this->createMock(TagService::class);
		$tags->method('syncItemTagNames')->willReturn(false);

		$result = $this->writer($tags)->create($this->itemData(), []);

		$this->assertSame(['errors' => ['tags' => 'Failed to save item tags. Please try again.']], $result);
		$this->assertSame(0, $this->countItems());
	}

	public function testCreateRollsBackAndReportsUnexpectedFailure(): void
	{
		$tags = $this->createMock(TagService::class);
		$tags->method('syncItemTagNames')->willThrowException(new RuntimeException('Database went away'));

		$result = $this->writer($tags)->create($this->itemData(), []);

		$this->assertSame(['error' => 'Failed to save item. Please try again.'], $result);
		$this->assertSame(0, $this->countItems());
		$this->assertLogContains('error', 'Failed to create item or sync tags: Database went away');
	}

	/*
	|--------------------------------------------------------------------------
	| update
	|--------------------------------------------------------------------------
	*/

	private function existingItem(): int
	{
		$this->db->table('items')->insert($this->itemData(['title' => 'Before']));

		return (int) $this->db->insertID();
	}

	public function testUpdateChangesItemAndReplacesTags(): void
	{
		$itemId = $this->existingItem();
		$old    = $this->createTag('Old');
		$new    = $this->createTag('New');
		$this->db->table('item_tags')->insert(['item_id' => $itemId, 'tag_id' => $old]);

		$result = $this->writer()->update($itemId, ['title' => 'After'], ['New']);

		$this->assertSame(['id' => $itemId], $result);
		$this->assertSame('After', $this->db->table('items')->where('id', $itemId)->get()->getRowArray()['title']);
		$this->assertSame([$new], $this->tagIdsOf($itemId));
	}

	public function testUpdateWithNullTagsKeepsExistingTags(): void
	{
		$itemId = $this->existingItem();
		$tag    = $this->createTag('Kept');
		$this->db->table('item_tags')->insert(['item_id' => $itemId, 'tag_id' => $tag]);

		$this->writer()->update($itemId, ['title' => 'After'], null);

		$this->assertSame([$tag], $this->tagIdsOf($itemId));
	}

	public function testUpdateRollsBackAndReportsUnexpectedFailure(): void
	{
		$itemId = $this->existingItem();

		$tags = $this->createMock(TagService::class);
		$tags->method('syncItemTagNames')->willThrowException(new RuntimeException('Lock timeout'));

		$result = $this->writer($tags)->update($itemId, ['title' => 'After'], []);

		$this->assertSame(['error' => 'Failed to update item. Please try again.'], $result);
		$this->assertSame('Before', $this->db->table('items')->where('id', $itemId)->get()->getRowArray()['title']);
		$this->assertLogContains('error', 'Failed to update item or synchronize tags: Lock timeout');
	}
}
