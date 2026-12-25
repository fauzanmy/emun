<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Libraries\Items\ItemPolicy;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ItemFeatureFixtures;

/**
 * Characterization tests for ItemController::store and ::update.
 *
 * They pin the current behaviour (validation order, permission rules,
 * flash messages, owner/tag/lock handling) before the controller is
 * split up. Some messages are intentionally inconsistent in language;
 * that is current behaviour, not a test mistake.
 *
 * @internal
 */
final class ItemStoreUpdateTest extends CIUnitTestCase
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

	/**
	 * @param array<string, mixed> $overrides
	 *
	 * @return array<string, mixed>
	 */
	private function storePayload(int $collectionId, array $overrides = []): array
	{
		return array_merge([
			'title'           => 'Stored item',
			'description'     => 'A description',
			'collection_id'   => (string) $collectionId,
			'item_type'       => 'document',
			'metadata_schema' => 'general',
			'metadata'        => ['language' => 'en'],
		], $overrides);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function latestItem(): array
	{
		return $this->db->table('items')
			->orderBy('id', 'DESC')
			->get(1)
			->getRowArray();
	}

	/*
	|--------------------------------------------------------------------------
	| Store
	|--------------------------------------------------------------------------
	*/

	public function testStoreCreatesItemWithOwnerTagsAndMetadata(): void
	{
		$admin        = $this->createUser('admin');
		$owner        = $this->createUser('author');
		$collectionId = $this->createCollection((int) $admin->id);
		$tagA         = $this->createTag('Alpha');
		$tagB         = $this->createTag('Beta');

		$response = $this->postAs($admin, 'dash/items', $this->storePayload($collectionId, [
			'status'   => 'published',
			'owner_id' => (string) $owner->id,
			// Names match existing tags without regard to letter case.
			'tags'     => 'alpha,  BETA , Alpha',
		]));

		$this->assertRedirectWithFlash($response, 'success', 'Item created.');
		$this->assertSame(url_to('dashboard.items.index'), $response->getRedirectUrl());

		$item = $this->latestItem();

		$this->assertSame('Stored item', $item['title']);
		$this->assertSame('A description', $item['description']);
		$this->assertSame('published', $item['status']);
		$this->assertSame($collectionId, (int) $item['collection_id']);
		$this->assertSame((int) $owner->id, (int) $item['owner_id']);
		$this->assertSame((int) $admin->id, (int) $item['created_by']);
		$this->assertSame('general', $item['metadata_schema']);
		$this->assertSame('stored-item', $item['slug']);
		$this->assertNotEmpty($item['ulid']);
		$this->assertSame('en', json_decode((string) $item['metadata'], true)['language'] ?? null);
		$this->assertSame([$tagA, $tagB], $this->fetchItemTagIds((int) $item['id']));
	}

	public function testStoreDefaultsToDraftAndForcesOwnOwnershipForAuthor(): void
	{
		$author       = $this->createUser('author');
		$other        = $this->createUser('author');
		$collectionId = $this->createCollection((int) $author->id);

		$response = $this->postAs($author, 'dash/items', $this->storePayload($collectionId, [
			// Authors cannot assign owners: this must be ignored.
			'owner_id'    => (string) $other->id,
			'description' => '',
		]));

		$this->assertRedirectWithFlash($response, 'success', 'Item created.');

		$item = $this->latestItem();

		$this->assertSame('draft', $item['status']);
		$this->assertSame((int) $author->id, (int) $item['owner_id']);
		$this->assertNull($item['description']);
	}

	public function testStorePublishedWithoutPublishPermissionIsNotFound(): void
	{
		$author       = $this->createUser('author');
		$collectionId = $this->createCollection((int) $author->id);

		$this->assertPostNotFound($author, 'dash/items', $this->storePayload($collectionId, [
			'status' => 'published',
		]));

		$this->assertSame(0, $this->countItems());
	}

	public function testStoreRequiresCollectionEvenForDraft(): void
	{
		$admin = $this->createUser('admin');

		$response = $this->postAs($admin, 'dash/items', $this->storePayload(0, [
			'collection_id' => '',
			'owner_id'      => (string) $admin->id,
			'status'        => 'draft',
		]));

		$this->assertRedirectWithFlash($response, 'errors', [
			'collection_id' => 'Please select a valid collection.',
		]);
		$this->assertSame(0, $this->countItems());
	}

	public function testStoreRejectsInactiveOrUnknownSchema(): void
	{
		$admin        = $this->createUser('admin');
		$collectionId = $this->createCollection((int) $admin->id);

		$response = $this->postAs($admin, 'dash/items', $this->storePayload($collectionId, [
			'metadata_schema' => 'does_not_exist',
			'owner_id'        => (string) $admin->id,
		]));

		$this->assertRedirectWithFlash($response, 'errors', [
			'metadata_schema' => 'Please select a valid active metadata schema.',
		]);
		$this->assertSame(0, $this->countItems());
	}

	public function testStoreRejectsMissingMetadata(): void
	{
		$admin        = $this->createUser('admin');
		$collectionId = $this->createCollection((int) $admin->id);

		$payload = $this->storePayload($collectionId, ['owner_id' => (string) $admin->id]);
		unset($payload['metadata']);

		$response = $this->postAs($admin, 'dash/items', $payload);

		$this->assertRedirectWithFlash($response, 'errors', [
			'metadata' => 'Invalid metadata submission.',
		]);
		$this->assertSame(0, $this->countItems());
	}

	public function testStoreRejectsInactiveOwner(): void
	{
		$admin        = $this->createUser('admin');
		$collectionId = $this->createCollection((int) $admin->id);

		$response = $this->postAs($admin, 'dash/items', $this->storePayload($collectionId, [
			'owner_id' => '999999',
		]));

		$this->assertRedirectWithFlash($response, 'errors', [
			'owner_id' => 'Selected owner account does not exist or is not active.',
		]);
		$this->assertSame(0, $this->countItems());
	}

	public function testStoreRejectsNonNumericOwner(): void
	{
		$admin        = $this->createUser('admin');
		$collectionId = $this->createCollection((int) $admin->id);

		$response = $this->postAs($admin, 'dash/items', $this->storePayload($collectionId, [
			'owner_id' => 'abc',
		]));

		$this->assertRedirectWithFlash($response, 'errors', [
			'owner_id' => 'Please select a valid owner account.',
		]);
	}

	public function testStoreCreatesMissingTagsForUserWhoMayCreateTags(): void
	{
		$admin        = $this->createUser('admin');
		$collectionId = $this->createCollection((int) $admin->id);
		$existing     = $this->createTag('Alpha');

		$this->postAs($admin, 'dash/items', $this->storePayload($collectionId, [
			'owner_id' => (string) $admin->id,
			'tags'     => 'Alpha, Brand   New',
		]));

		$newTag = $this->db->table('tags')->where('name', 'Brand New')->get()->getRowArray();

		$this->assertNotNull($newTag);
		$this->assertSame('brand-new', $newTag['slug']);
		$this->assertSame(
			[$existing, (int) $newTag['id']],
			$this->fetchItemTagIds((int) $this->latestItem()['id'])
		);
	}

	public function testStoreWithUnknownTagForAuthorRollsBackTheItem(): void
	{
		$author       = $this->createUser('author');
		$collectionId = $this->createCollection((int) $author->id);

		$response = $this->postAs($author, 'dash/items', $this->storePayload($collectionId, [
			'tags' => 'Nope',
		]));

		$this->assertRedirectWithFlash($response, 'errors', [
			'tags' => 'These tags do not exist yet: Nope. Ask an editor to create them, or remove them.',
		]);
		$this->assertSame(0, $this->countItems(), 'The item insert must be rolled back.');
		$this->assertSame(0, $this->db->table('tags')->countAllResults(), 'No tag may be created.');
	}

	public function testStoreRollsBackNewTagsWhenTheItemFails(): void
	{
		$admin        = $this->createUser('admin');
		$collectionId = $this->createCollection((int) $admin->id);

		$this->postAs($admin, 'dash/items', $this->storePayload($collectionId, [
			'owner_id' => (string) $admin->id,
			'tags'     => 'Fresh, ' . str_repeat('x', 101),
		]));

		$this->assertSame(0, $this->countItems());
		$this->assertSame(0, $this->db->table('tags')->countAllResults());
	}

	public function testStoreGeneratesUniqueSlugForDuplicateTitle(): void
	{
		$admin        = $this->createUser('admin');
		$collectionId = $this->createCollection((int) $admin->id);
		$payload      = $this->storePayload($collectionId, ['owner_id' => (string) $admin->id]);

		$this->postAs($admin, 'dash/items', $payload);
		$first = $this->latestItem();

		$this->postAs($admin, 'dash/items', $payload);
		$second = $this->latestItem();

		$this->assertNotSame((int) $first['id'], (int) $second['id']);
		$this->assertNotSame($first['slug'], $second['slug']);
	}

	/*
	|--------------------------------------------------------------------------
	| Update
	|--------------------------------------------------------------------------
	*/

	/**
	 * @param array<string, mixed> $overrides
	 *
	 * @return array<string, mixed>
	 */
	private function updatePayload(array $overrides = []): array
	{
		return array_merge([
			'title'           => 'Updated title',
			'description'     => 'Updated description',
			'collection_id'   => '',
			'item_type'       => 'document',
			'status'          => 'draft',
			'metadata_schema' => 'general',
			'metadata'        => ['language' => 'id'],
		], $overrides);
	}

	public function testEditorUpdatesAnotherUsersItemAndPublishesIt(): void
	{
		$owner        = $this->createUser('author');
		$editor       = $this->createUser('editor');
		$collectionId = $this->createCollection((int) $editor->id);
		$tagId        = $this->createTag('Gamma');
		$itemId       = $this->createItem((int) $owner->id);
		$slugBefore   = $this->fetchItem($itemId)['slug'];

		$response = $this->postAs($editor, 'dash/items/' . $itemId, $this->updatePayload([
			'collection_id' => (string) $collectionId,
			'status'        => 'published',
			'owner_id'      => (string) $owner->id,
			'tags'          => 'gamma',
		]));

		$this->assertRedirectWithFlash($response, 'success', 'Item updated.');
		$this->assertSame(url_to('dashboard.items.index'), $response->getRedirectUrl());

		$item = $this->fetchItem($itemId);

		$this->assertSame('Updated title', $item['title']);
		$this->assertSame($slugBefore, $item['slug'], 'A title change must not change the slug.');
		$this->assertSame('published', $item['status']);
		$this->assertSame($collectionId, (int) $item['collection_id']);
		$this->assertSame('id', json_decode((string) $item['metadata'], true)['language'] ?? null);
		$this->assertSame([$tagId], $this->fetchItemTagIds($itemId));
	}

	public function testUpdateAllowsDraftWithoutCollection(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem((int) $author->id);

		$response = $this->postAs($author, 'dash/items/' . $itemId, $this->updatePayload());

		$this->assertRedirectWithFlash($response, 'success', 'Item updated.');
		$this->assertNull($this->fetchItem($itemId)['collection_id']);
	}

	public function testUpdateRequiresCollectionWhenNotDraft(): void
	{
		$editor = $this->createUser('editor');
		$itemId = $this->createItem((int) $editor->id);

		$response = $this->postAs($editor, 'dash/items/' . $itemId, $this->updatePayload([
			'status'   => 'published',
			'owner_id' => (string) $editor->id,
		]));

		$this->assertRedirectWithFlash($response, 'errors', [
			'collection_id' => 'A valid collection is required.',
		]);
		$this->assertSame('draft', $this->fetchItem($itemId)['status']);
	}

	public function testUpdateRejectsUnknownCollection(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem((int) $author->id);

		$response = $this->postAs($author, 'dash/items/' . $itemId, $this->updatePayload([
			'collection_id' => '999999',
		]));

		$this->assertRedirectWithFlash($response, 'errors', [
			'collection_id' => 'Please select a valid collection.',
		]);
	}

	public function testUpdateKeepsOwnerWhenUserCannotAssignOwner(): void
	{
		$author = $this->createUser('author');
		$other  = $this->createUser('author');
		$itemId = $this->createItem((int) $author->id);

		$this->postAs($author, 'dash/items/' . $itemId, $this->updatePayload([
			'owner_id' => (string) $other->id,
		]));

		$this->assertSame((int) $author->id, (int) $this->fetchItem($itemId)['owner_id']);
	}

	public function testUpdatePreservesMetadataFieldsNotSubmitted(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem((int) $author->id, [
			'metadata' => json_encode(['language' => 'en', 'source' => 'Archive']),
		]);

		$this->postAs($author, 'dash/items/' . $itemId, $this->updatePayload([
			'metadata' => ['language' => 'fr'],
		]));

		$metadata = json_decode((string) $this->fetchItem($itemId)['metadata'], true);

		$this->assertSame('fr', $metadata['language'] ?? null);
		$this->assertSame('Archive', $metadata['source'] ?? null);
	}

	public function testUpdateWithUnknownSchemaKeepsItemUnchanged(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem((int) $author->id);

		$response = $this->postAs($author, 'dash/items/' . $itemId, $this->updatePayload([
			'metadata_schema' => 'does_not_exist',
		]));

		$this->assertRedirectWithFlash($response, 'errors', [
			'metadata_schema' => 'Metadata schema tidak tersedia atau tidak valid. Silakan pilih schema yang aktif.',
		]);
		$this->assertSame('Fixture item', $this->fetchItem($itemId)['title']);
	}

	public function testUpdateWithUnknownTagRollsBackChanges(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem((int) $author->id);

		$response = $this->postAs($author, 'dash/items/' . $itemId, $this->updatePayload([
			'tags' => 'Nope',
		]));

		$this->assertRedirectWithFlash($response, 'errors', [
			'tags' => 'These tags do not exist yet: Nope. Ask an editor to create them, or remove them.',
		]);
		$this->assertSame('Fixture item', $this->fetchItem($itemId)['title']);
	}

	public function testAuthorCannotUpdateAnotherUsersItem(): void
	{
		$owner  = $this->createUser('author');
		$author = $this->createUser('author');
		$itemId = $this->createItem((int) $owner->id);

		$this->assertPostNotFound($author, 'dash/items/' . $itemId, $this->updatePayload());
		$this->assertSame('Fixture item', $this->fetchItem($itemId)['title']);
	}

	public function testAuthorCannotUpdateOwnLockedItem(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem((int) $author->id, ['is_locked' => true]);

		$response = $this->postAs($author, 'dash/items/' . $itemId, $this->updatePayload());

		$this->assertRedirectWithFlash(
			$response,
			'error',
			'This item is locked and can only be edited by a manager.'
		);
		$this->assertSame(url_to('dashboard.items.show', $itemId), $response->getRedirectUrl());
		$this->assertSame('Fixture item', $this->fetchItem($itemId)['title']);
	}

	public function testLockManagerCanLockAndUnlockItem(): void
	{
		$editor = $this->createUser('editor');
		$itemId = $this->createItem((int) $editor->id);

		$this->postAs($editor, 'dash/items/' . $itemId, $this->updatePayload([
			'owner_id'  => (string) $editor->id,
			'is_locked' => '1',
		]));
		$this->assertTrue((new ItemPolicy())->isLocked($this->fetchItem($itemId)));

		$this->postAs($editor, 'dash/items/' . $itemId, $this->updatePayload([
			'owner_id' => (string) $editor->id,
		]));
		$this->assertFalse((new ItemPolicy())->isLocked($this->fetchItem($itemId)));
	}

	public function testUpdateIgnoresLockFieldWithoutLockPermission(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem((int) $author->id);

		$this->postAs($author, 'dash/items/' . $itemId, $this->updatePayload([
			'is_locked' => '1',
		]));

		$this->assertFalse((new ItemPolicy())->isLocked($this->fetchItem($itemId)));
	}

	public function testAuthorCannotPublishOwnItem(): void
	{
		$author       = $this->createUser('author');
		$collectionId = $this->createCollection((int) $author->id);
		$itemId       = $this->createItem((int) $author->id);

		$this->assertPostNotFound($author, 'dash/items/' . $itemId, $this->updatePayload([
			'collection_id' => (string) $collectionId,
			'status'        => 'published',
		]));
		$this->assertSame('draft', $this->fetchItem($itemId)['status']);
	}

	public function testUpdateOfMissingItemIsNotFound(): void
	{
		$this->assertPostNotFound($this->createUser('editor'), 'dash/items/999999', $this->updatePayload());
	}

	/*
	|--------------------------------------------------------------------------
	| Slug
	|--------------------------------------------------------------------------
	*/

	public function testStoreUsesPostedSlug(): void
	{
		$admin        = $this->createUser('admin');
		$collectionId = $this->createCollection((int) $admin->id);

		$this->postAs($admin, 'dash/items', $this->storePayload($collectionId, [
			'owner_id' => (string) $admin->id,
			'slug'     => '  My Custom Slug!  ',
		]));

		$this->assertSame('my-custom-slug', $this->latestItem()['slug']);
	}

	public function testStoreBuildsSlugFromTitleWhenSlugEmpty(): void
	{
		$admin        = $this->createUser('admin');
		$collectionId = $this->createCollection((int) $admin->id);

		$this->postAs($admin, 'dash/items', $this->storePayload($collectionId, [
			'owner_id' => (string) $admin->id,
			'slug'     => '',
		]));

		$this->assertSame('stored-item', $this->latestItem()['slug']);
	}

	public function testUpdateKeepsSlugWhenTitleChanges(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem((int) $author->id, ['slug' => 'original-slug']);

		$this->postAs($author, 'dash/items/' . $itemId, $this->updatePayload([
			'title' => 'A completely new title',
			'slug'  => 'original-slug',
		]));

		$item = $this->fetchItem($itemId);

		$this->assertSame('A completely new title', $item['title']);
		$this->assertSame('original-slug', $item['slug']);
	}

	public function testUpdateChangesSlugWhenUserEditsIt(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem((int) $author->id, ['slug' => 'original-slug']);

		$this->postAs($author, 'dash/items/' . $itemId, $this->updatePayload([
			'slug' => 'New Manual Slug',
		]));

		$this->assertSame('new-manual-slug', $this->fetchItem($itemId)['slug']);
	}

	public function testUpdateRebuildsSlugFromTitleWhenFieldCleared(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem((int) $author->id, ['slug' => 'original-slug']);

		$this->postAs($author, 'dash/items/' . $itemId, $this->updatePayload([
			'slug' => '',
		]));

		$this->assertSame('updated-title', $this->fetchItem($itemId)['slug']);
	}

	public function testUpdateMakesManualSlugUniqueAgainstOtherItems(): void
	{
		$author = $this->createUser('author');
		$this->createItem((int) $author->id, ['slug' => 'taken-slug']);
		$itemId = $this->createItem((int) $author->id, ['slug' => 'original-slug']);

		$this->postAs($author, 'dash/items/' . $itemId, $this->updatePayload([
			'slug' => 'taken-slug',
		]));

		$this->assertSame('taken-slug-1', $this->fetchItem($itemId)['slug']);
	}

	public function testUpdateFillsMissingSlugFromTitle(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem((int) $author->id, ['slug' => '']);

		$this->postAs($author, 'dash/items/' . $itemId, $this->updatePayload());

		$this->assertSame('updated-title', $this->fetchItem($itemId)['slug']);
	}
}
