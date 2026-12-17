<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Tests\Support\ItemFeatureFixtures;

/**
 * Characterization tests for ItemController::index: access scope,
 * filters, search, sorting, trash view and the All/Trash counters.
 *
 * @internal
 */
final class ItemIndexTest extends CIUnitTestCase
{
	use DatabaseTestTrait;
	use FeatureTestTrait;
	use AuthenticationTesting;
	use ItemFeatureFixtures;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;   // run all migrations (App + Shield)
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	protected function setUp(): void
	{
		parent::setUp();
		$this->setUpItemFixtures();
	}

	protected function tearDown(): void
	{
		$this->tearDownItemFixtures();
		parent::tearDown();
	}

	private function index(User $user, string $query = ''): TestResponse
	{
		$result = $this->actingAs($user)->get('dash/items' . ($query !== '' ? '?' . $query : ''));

		$this->assertTrue($result->isOK(), 'The item index should render.');

		return $result;
	}

	/**
	 * Assert that the given titles appear in the page in this order.
	 *
	 * @param list<string> $titles
	 */
	private function assertTitleOrder(TestResponse $result, array $titles): void
	{
		$body      = (string) $result->response()->getBody();
		$positions = [];

		foreach ($titles as $title) {
			$position = strpos($body, $title);
			$this->assertNotFalse($position, sprintf('"%s" should be listed.', $title));
			$positions[] = $position;
		}

		$sorted = $positions;
		sort($sorted);

		$this->assertSame($sorted, $positions, 'Items are not listed in the expected order.');
	}

	public function testAuthorSeesOnlyOwnItemsAndOwnCounters(): void
	{
		$author = $this->createUser('author');
		$other  = $this->createUser('author');

		$this->createItem((int) $author->id, ['title' => 'Mine one']);
		$trashed = $this->createItem((int) $author->id, ['title' => 'Mine trashed']);
		$this->trashItem($trashed);
		$this->createItem((int) $other->id, ['title' => 'Someone else']);
		$othersTrashed = $this->createItem((int) $other->id, ['title' => 'Other trashed']);
		$this->trashItem($othersTrashed);

		$result = $this->index($author);

		$result->assertSee('Mine one');
		$result->assertDontSee('Someone else');
		$result->assertDontSee('Mine trashed');
		$result->assertSee('All (1)');
		$result->assertSee('Trash (1)');
	}

	public function testEditorSeesAllItemsAndGlobalCounters(): void
	{
		$editor = $this->createUser('editor');
		$author = $this->createUser('author');

		$this->createItem((int) $editor->id, ['title' => 'Editor item']);
		$this->createItem((int) $author->id, ['title' => 'Author item']);
		$trashed = $this->createItem((int) $author->id, ['title' => 'Trashed item']);
		$this->trashItem($trashed);

		$result = $this->index($editor);

		$result->assertSee('Editor item');
		$result->assertSee('Author item');
		$result->assertDontSee('Trashed item');
		$result->assertSee('All (2)');
		$result->assertSee('Trash (1)');
	}

	public function testTrashViewListsOnlyTrashedItemsInScope(): void
	{
		$author = $this->createUser('author');
		$other  = $this->createUser('author');

		$this->createItem((int) $author->id, ['title' => 'Active item']);
		$mine = $this->createItem((int) $author->id, ['title' => 'My trashed item']);
		$this->trashItem($mine);
		$theirs = $this->createItem((int) $other->id, ['title' => 'Their trashed item']);
		$this->trashItem($theirs);

		$result = $this->index($author, 'view=trash');

		$result->assertSee('My trashed item');
		$result->assertDontSee('Active item');
		$result->assertDontSee('Their trashed item');
	}

	public function testStatusFilter(): void
	{
		$editor = $this->createUser('editor');

		$this->createItem((int) $editor->id, ['title' => 'Draft item', 'status' => 'draft']);
		$this->createItem((int) $editor->id, ['title' => 'Published item', 'status' => 'published']);

		$result = $this->index($editor, 'status=published');

		$result->assertSee('Published item');
		$result->assertDontSee('Draft item');
	}

	public function testUnknownStatusIsIgnored(): void
	{
		$editor = $this->createUser('editor');

		$this->createItem((int) $editor->id, ['title' => 'Draft item', 'status' => 'draft']);
		$this->createItem((int) $editor->id, ['title' => 'Published item', 'status' => 'published']);

		$result = $this->index($editor, 'status=bogus');

		$result->assertSee('Published item');
		$result->assertSee('Draft item');
	}

	public function testCollectionFilter(): void
	{
		$editor = $this->createUser('editor');
		$first  = $this->createCollection((int) $editor->id);
		$second = $this->createCollection((int) $editor->id);

		$this->createItem((int) $editor->id, ['title' => 'In first', 'collection_id' => $first]);
		$this->createItem((int) $editor->id, ['title' => 'In second', 'collection_id' => $second]);

		$result = $this->index($editor, 'collection=' . $first);

		$result->assertSee('In first');
		$result->assertDontSee('In second');
	}

	public function testSearchMatchesTitleCollectionNameAndMetadata(): void
	{
		$editor       = $this->createUser('editor');
		$collectionId = $this->createCollection((int) $editor->id);
		$this->db->table('collections')->where('id', $collectionId)->update(['name' => 'Zebra archive']);

		$this->createItem((int) $editor->id, ['title' => 'Zebra in title']);
		$this->createItem((int) $editor->id, ['title' => 'Via collection', 'collection_id' => $collectionId]);
		$this->createItem((int) $editor->id, [
			'title'    => 'Via metadata',
			'metadata' => json_encode(['source' => 'zebra notes']),
		]);
		$this->createItem((int) $editor->id, ['title' => 'Unrelated item']);

		$result = $this->index($editor, 'q=zebra');

		$result->assertSee('Zebra in title');
		$result->assertSee('Via collection');
		$result->assertSee('Via metadata');
		$result->assertDontSee('Unrelated item');
	}

	public function testSortByTitle(): void
	{
		$editor = $this->createUser('editor');

		$this->createItem((int) $editor->id, ['title' => 'Bravo item']);
		$this->createItem((int) $editor->id, ['title' => 'Charlie item']);
		$this->createItem((int) $editor->id, ['title' => 'Alpha item']);

		$this->assertTitleOrder(
			$this->index($editor, 'sort=title_asc'),
			['Alpha item', 'Bravo item', 'Charlie item']
		);

		$this->assertTitleOrder(
			$this->index($editor, 'sort=title_desc'),
			['Charlie item', 'Bravo item', 'Alpha item']
		);
	}

	public function testSortByCreatedDate(): void
	{
		$editor = $this->createUser('editor');

		$this->createItem((int) $editor->id, ['title' => 'Older item', 'created_at' => '2026-01-01 10:00:00']);
		$this->createItem((int) $editor->id, ['title' => 'Newer item', 'created_at' => '2026-06-01 10:00:00']);

		$this->assertTitleOrder($this->index($editor), ['Newer item', 'Older item']);
		$this->assertTitleOrder($this->index($editor, 'sort=oldest'), ['Older item', 'Newer item']);
	}

	public function testTrashViewSortsByDeletionDateByDefault(): void
	{
		$editor = $this->createUser('editor');

		// Created in one order, deleted in the opposite order.
		$first = $this->createItem((int) $editor->id, [
			'title'      => 'Deleted last',
			'created_at' => '2026-01-01 10:00:00',
			'deleted_at' => '2026-06-02 10:00:00',
		]);
		$second = $this->createItem((int) $editor->id, [
			'title'      => 'Deleted first',
			'created_at' => '2026-02-01 10:00:00',
			'deleted_at' => '2026-06-01 10:00:00',
		]);

		$this->assertTitleOrder(
			$this->index($editor, 'view=trash'),
			['Deleted last', 'Deleted first']
		);
	}

	public function testListIsPaginatedByTwenty(): void
	{
		$editor = $this->createUser('editor');

		for ($i = 1; $i <= 21; $i++) {
			$this->createItem((int) $editor->id, [
				'title'      => sprintf('Paged item %02d', $i),
				'created_at' => sprintf('2026-01-01 10:00:%02d', $i),
			]);
		}

		$first = $this->index($editor);
		$first->assertSee('Paged item 21');
		$first->assertSee('Paged item 02');
		$first->assertDontSee('Paged item 01');

		// The pager does not read ?page= from the feature-test request URI,
		// so check for the link to page 2 instead of requesting it.
		$first->assertSee('page=2');
	}
}
