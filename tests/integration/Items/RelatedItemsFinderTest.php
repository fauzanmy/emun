<?php

declare(strict_types=1);

namespace Tests\Integration\Items;

use App\Libraries\Items\RelatedItemsFinder;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * @internal
 */
final class RelatedItemsFinderTest extends CIUnitTestCase
{
	use DatabaseTestTrait;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private int $userId;
	private int $collectionId;
	private int $otherCollectionId;

	protected function setUp(): void
	{
		parent::setUp();

		foreach (['item_tags', 'item_files', 'tags', 'items', 'collections', 'users'] as $table) {
			$this->db->table($table)->emptyTable();
		}

		$this->db->table('users')->insert([
			'username' => 'related-' . bin2hex(random_bytes(4)),
			'active'   => 1,
		]);
		$this->userId = (int) $this->db->insertID();

		$this->collectionId      = $this->createCollection('public');
		$this->otherCollectionId = $this->createCollection('public');
	}

	public function testRanksItemsBySharedTagsThenNewest(): void
	{
		[$t1, $t2, $t3] = [$this->createTag('a'), $this->createTag('b'), $this->createTag('c')];

		$current = $this->createItem($this->collectionId, [$t1, $t2, $t3]);
		$one     = $this->createItem($this->otherCollectionId, [$t1], '2026-01-03 00:00:00');
		$three   = $this->createItem($this->otherCollectionId, [$t1, $t2, $t3], '2026-01-01 00:00:00');
		$twoOld  = $this->createItem($this->otherCollectionId, [$t1, $t2], '2026-01-01 00:00:00');
		$twoNew  = $this->createItem($this->otherCollectionId, [$t2, $t3], '2026-01-02 00:00:00');

		$this->assertSame(
			[$three, $twoNew, $twoOld, $one],
			$this->findIds($current, [$t1, $t2, $t3], 10)
		);
	}

	public function testFillsRemainingSlotsFromSameCollectionWithoutDuplicates(): void
	{
		$tag = $this->createTag('a');

		$current  = $this->createItem($this->collectionId, [$tag]);
		$tagged   = $this->createItem($this->collectionId, [$tag], '2026-01-01 00:00:00');
		$sibling  = $this->createItem($this->collectionId, [], '2026-01-02 00:00:00');
		$this->createItem($this->otherCollectionId, [], '2026-01-05 00:00:00');

		$this->assertSame(
			[$tagged, $sibling],
			$this->findIds($current, [$tag], 6)
		);
	}

	public function testRespectsLimit(): void
	{
		$current = $this->createItem($this->collectionId);

		for ($i = 0; $i < 5; $i++) {
			$this->createItem($this->collectionId);
		}

		$this->assertCount(3, $this->findIds($current, [], 3));
		$this->assertSame([], $this->findIds($current, [], 0));
	}

	public function testExcludesItemsThatAreNotPublic(): void
	{
		$tag     = $this->createTag('a');
		$hidden  = $this->createCollection('private');
		$current = $this->createItem($this->collectionId, [$tag]);

		$this->createItem($this->collectionId, [$tag], null, 'draft');
		$this->createItem($hidden, [$tag]);
		$trashed = $this->createItem($this->collectionId, [$tag]);
		$this->db->table('items')->where('id', $trashed)->update(['deleted_at' => date('Y-m-d H:i:s')]);

		$this->assertSame([], $this->findIds($current, [$tag], 6));
	}

	public function testSharedCreatorOutranksNewerSibling(): void
	{
		$current = $this->createItem($this->collectionId, [], null, 'published', null, [
			'creators' => [['name' => 'Pramoedya Ananta Toer', 'type' => 'person']],
		]);

		$sameCreator = $this->createItem($this->collectionId, [], '2026-01-01 00:00:00', 'published', null, [
			'contributors' => [['name' => '  pramoedya  ananta toer ']],
		]);
		$newer = $this->createItem($this->collectionId, [], '2026-01-09 00:00:00');

		$this->assertSame([$sameCreator, $newer], $this->findIds($current, [], 6));
	}

	public function testSharedSubjectsAndTitleKeywordsRaiseTheScore(): void
	{
		$current = $this->createItem($this->collectionId, [], null, 'published', 'Peta kota Batavia', [
			'subjects' => 'Sejarah; Kolonial',
		]);

		$subjects = $this->createItem($this->collectionId, [], '2026-01-01 00:00:00', 'published', null, [
			'subjects' => 'kolonial, sejarah',
		]);
		$keyword = $this->createItem($this->collectionId, [], '2026-01-02 00:00:00', 'published', 'Batavia dan sekitarnya');
		$plain   = $this->createItem($this->collectionId, [], '2026-01-09 00:00:00');

		$this->assertSame([$subjects, $keyword, $plain], $this->findIds($current, [], 6));
	}

	public function testStopWordsAndShortWordsDoNotCount(): void
	{
		$current = $this->createItem($this->collectionId, [], null, 'published', 'Ini dan itu di');

		$stopWords = $this->createItem($this->collectionId, [], '2026-01-01 00:00:00', 'published', 'ini dan itu di');
		$newer     = $this->createItem($this->collectionId, [], '2026-01-09 00:00:00');

		$this->assertSame([$newer, $stopWords], $this->findIds($current, [], 6));
	}

	public function testDoesNotExposeScoringFields(): void
	{
		$tag     = $this->createTag('a');
		$current = $this->createItem($this->collectionId, [$tag]);
		$this->createItem($this->collectionId, [$tag], null, 'published', null, ['language' => 'id']);

		$row = (new RelatedItemsFinder())->find($this->fetchItem($current), [$tag], 6)[0];

		$this->assertArrayNotHasKey('metadata', $row);
		$this->assertArrayNotHasKey('shared_tags', $row);
		$this->assertArrayNotHasKey('related_score', $row);
	}

	public function testAttachesThumbnailKey(): void
	{
		$current = $this->createItem($this->collectionId);
		$this->createItem($this->collectionId);

		$items = (new RelatedItemsFinder())->find($this->fetchItem($current), [], 6);

		$this->assertCount(1, $items);
		$this->assertArrayHasKey('thumbnail', $items[0]);
		$this->assertNull($items[0]['thumbnail']);
	}

	/**
	 * @param list<int> $tagIds
	 * @return list<int>
	 */
	private function findIds(int $itemId, array $tagIds, int $limit): array
	{
		$items = (new RelatedItemsFinder())->find($this->fetchItem($itemId), $tagIds, $limit);

		return array_map(static fn (array $row): int => (int) $row['id'], $items);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function fetchItem(int $id): array
	{
		return $this->db->table('items')->where('id', $id)->get()->getRowArray();
	}

	private function createCollection(string $visibility): int
	{
		$suffix = bin2hex(random_bytes(4));

		$this->db->table('collections')->insert([
			'created_by' => $this->userId,
			'name'       => 'Collection ' . $suffix,
			'slug'       => 'collection-' . $suffix,
			'visibility' => $visibility,
		]);

		return (int) $this->db->insertID();
	}

	private function createTag(string $name): int
	{
		$this->db->table('tags')->insert([
			'name' => $name . '-' . bin2hex(random_bytes(3)),
			'slug' => $name . '-' . bin2hex(random_bytes(3)),
		]);

		return (int) $this->db->insertID();
	}

	/**
	 * @param list<int>                 $tagIds
	 * @param array<string, mixed>|null $metadata
	 */
	private function createItem(
		int $collectionId,
		array $tagIds = [],
		?string $createdAt = null,
		string $status = 'published',
		?string $title = null,
		?array $metadata = null
	): int {
		$ulid = strtoupper(bin2hex(random_bytes(13)));

		$this->db->table('items')->insert([
			'ulid'            => $ulid,
			'collection_id'   => $collectionId,
			'created_by'      => $this->userId,
			'owner_id'        => $this->userId,
			// Single opaque token: no shared title keywords unless asked.
			'title'           => $title ?? $ulid,
			'slug'            => 'item-' . strtolower($ulid),
			'item_type'       => 'document',
			'status'          => $status,
			'metadata_schema' => $metadata === null ? null : 'general',
			'metadata'        => $metadata === null ? null : json_encode($metadata),
			'created_at'      => $createdAt ?? date('Y-m-d H:i:s'),
		]);

		$id = (int) $this->db->insertID();

		foreach ($tagIds as $tagId) {
			$this->db->table('item_tags')->insert(['item_id' => $id, 'tag_id' => $tagId]);
		}

		return $id;
	}
}
